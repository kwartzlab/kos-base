<?php

namespace Tests\Feature\Http;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Photos are saved the way members, teams and tools have always had them: turned the right way
 * up, as a JPEG, and in 512, 256 and 128 px sizes (App\Support\Images, Intervention Image).
 *
 * Why: the image library was upgraded from v2 to v4, which changed its whole interface. A phone
 * photo saved sideways, or a missing size, would show up across the member pages.
 */
final class PhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> files this test wrote under public/storage/images, removed afterwards */
    private array $written = [];

    protected function tearDown(): void
    {
        foreach ($this->written as $pattern) {
            foreach (glob($pattern) as $file) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    /**
     * A phone photo stored sideways with a "rotate 90°" camera flag (EXIF orientation 6).
     *
     * Expects: the saved JPEG is turned upright (40 wide by 20 high becomes 20 by 40, and the
     * left edge, red, ends up on top), and the three square sizes are saved.
     */
    public function test_an_uploaded_photo_is_turned_upright_and_saved_in_every_size(): void
    {
        $response = $this->actingAs(User::factory()->active()->create())->post('/image-crop/users', [
            'photo_type' => 'users',
            'id' => 'new',
            'image' => 'data:image/jpeg;base64,'.base64_encode($this->sidewaysJpeg()),
        ])->assertOk();

        $base = public_path('storage/images/users/'.$response->json('filename'));
        $this->written[] = $base.'*';
        [$width, $height] = getimagesize($base.'.jpeg');
        $this->assertSame([20, 40], [$width, $height], 'turned upright');
        $this->assertSame(IMAGETYPE_JPEG, exif_imagetype($base.'.jpeg'));
        $top = imagecolorsforindex($img = imagecreatefromjpeg($base.'.jpeg'), imagecolorat($img, 10, 2));
        $this->assertGreaterThan(200, $top['red'], 'the left edge (red) is on top');
        $this->assertLessThan(60, $top['blue']);
        foreach ([512, 256, 128] as $size) {
            $this->assertSame([$size, $size], array_slice(getimagesize("$base-{$size}px.jpeg"), 0, 2), "$size px size");
        }
    }

    /**
     * generate:thumbnails rebuilds the sizes from a member's original photo. A photo that isn't
     * square is padded with white to a square first, so it isn't stretched.
     *
     * Expects: a JPEG of the PNG original, the three square sizes, and white padding above and
     * below a wide photo.
     */
    public function test_regenerating_thumbnails_pads_a_photo_to_a_white_square(): void
    {
        $name = 'phototest-'.uniqid();
        $base = public_path("storage/images/users/$name");
        $this->written[] = $base.'*';
        $png = imagecreatetruecolor(60, 30);
        imagefill($png, 0, 0, imagecolorallocate($png, 0, 0, 255));
        @mkdir(dirname($base), 0775, true);
        imagepng($png, $base.'.png');
        User::factory()->create(['photo' => $name]);

        $this->artisan('generate:thumbnails', ['--type' => 'users'])->assertSuccessful();

        $this->assertSame([60, 30], array_slice(getimagesize($base.'.jpeg'), 0, 2));
        foreach ([512, 256, 128] as $size) {
            $this->assertSame([$size, $size], array_slice(getimagesize("$base-{$size}px.jpeg"), 0, 2), "$size px size");
        }
        $thumb = imagecreatefromjpeg($base.'-128px.jpeg');
        $corner = imagecolorsforindex($thumb, imagecolorat($thumb, 64, 3));
        $middle = imagecolorsforindex($thumb, imagecolorat($thumb, 64, 64));
        $this->assertGreaterThan(230, min($corner['red'], $corner['green'], $corner['blue']), 'white padding above');
        $this->assertGreaterThan(200, $middle['blue'], 'the photo in the middle');
    }

    /** A 40x20 JPEG, red on the left and blue on the right, flagged "rotate 90° clockwise". */
    private function sidewaysJpeg(): string
    {
        $img = imagecreatetruecolor(40, 20);
        imagefilledrectangle($img, 0, 0, 19, 19, imagecolorallocate($img, 255, 0, 0));
        imagefilledrectangle($img, 20, 0, 39, 19, imagecolorallocate($img, 0, 0, 255));
        ob_start();
        imagejpeg($img, null, 95);
        $jpeg = ob_get_clean();

        // An EXIF block holding one tag: Orientation (0x0112) = 6.
        $tiff = "II\x2A\x00\x08\x00\x00\x00"."\x01\x00"."\x12\x01\x03\x00\x01\x00\x00\x00\x06\x00\x00\x00"."\x00\x00\x00\x00";
        $exif = "Exif\x00\x00".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }
}
