<?php

namespace Tests\Feature\Security;

use App\Models\FormSubmission;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\Slack\KosBot;
use Database\Seeders\FormsTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * kOS decides where a photo is saved and which files belong to it. The browser sends the kind of
 * photo, and the membership application sends the photo's file name, so both are checked.
 *
 * Every test uses a throwaway public folder, so real photos are never touched.
 */
final class PhotoFilesTest extends TestCase
{
    use RefreshDatabase;

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicPath = sys_get_temp_dir().'/kos-photos-'.bin2hex(random_bytes(6));
        foreach (['users', 'teams', 'gatekeepers'] as $folder) {
            File::makeDirectory("{$this->publicPath}/storage/images/{$folder}", 0755, true);
        }
        $this->app->usePublicPath($this->publicPath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);
        parent::tearDown();
    }

    /**
     * Photos belong to members, teams or gatekeepers, and each has its own folder.
     *
     * Expects: any other kind, or none, is refused with a validation error, and no file is saved
     * anywhere in the public folder.
     */
    #[DataProvider('unknownPhotoTypes')]
    public function test_a_photo_of_an_unknown_kind_is_refused_and_not_saved(mixed $type): void
    {
        $this->actingAs(User::factory()->active()->create())
            ->postJson('/image-crop', ['image' => $this->image(), 'photo_type' => $type])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo_type');

        $this->assertSame([], File::allFiles($this->publicPath));
    }

    public static function unknownPhotoTypes(): array
    {
        return [
            'another folder' => ['../../..'],
            'a known folder, then another' => ['users/../..'],
            'a kind kOS does not have' => ['documents'],
            'a list' => [['users']],
            'none' => [null],
        ];
    }

    /**
     * The photo page sends a PNG made by the cropping tool, but anyone can post to the same address
     * directly, with anything in the image field.
     *
     * Why: the bytes used to be written to the public folder before kOS checked they were an image,
     * so a non-image left a file behind and the answer was a server error (500).
     *
     * Expects: a validation error on the image, and no file saved anywhere in the public folder.
     */
    #[DataProvider('notImages')]
    public function test_something_that_is_not_an_image_is_refused_and_not_saved(mixed $image): void
    {
        $this->actingAs(User::factory()->active()->create())
            ->postJson('/image-crop/users', ['image' => $image, 'photo_type' => 'users'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');

        $this->assertSame([], File::allFiles($this->publicPath));
    }

    public static function notImages(): array
    {
        return [
            'text labelled as a PNG' => ['data:image/png;base64,'.base64_encode('this is not an image')],
            'PHP labelled as a PNG' => ['data:image/png;base64,'.base64_encode('<?php echo 1;')],
            'not base64' => ['data:image/png;base64,***'],
            'not a data address' => ['just some text'],
            'empty' => [''],
            'a list' => [['data:image/png;base64,']],
            'none' => [null],
        ];
    }

    /**
     * The three kinds of photo kOS has keep working.
     *
     * Expects: the photo is saved in the folder for its kind.
     */
    #[DataProvider('photoTypes')]
    public function test_each_known_kind_of_photo_is_saved_in_its_own_folder(string $type): void
    {
        $name = $this->actingAs(User::factory()->active()->create())
            ->post("/image-crop/{$type}", ['image' => $this->image(), 'photo_type' => $type])
            ->assertOk()
            ->json('filename');

        $this->assertFileExists("{$this->publicPath}/storage/images/{$type}/{$name}.jpeg");
    }

    /**
     * Uploads save into a folder that must already exist, and a new server only has the folders
     * that come with the code.
     *
     * Expects: each kind of photo has its folder in the repository.
     */
    #[DataProvider('photoTypes')]
    public function test_each_kind_of_photo_has_its_folder_on_a_new_server(string $type): void
    {
        $this->assertFileExists(base_path("storage/app/public/images/{$type}/.gitkeep"));
    }

    public static function photoTypes(): array
    {
        return [['users'], ['teams'], ['gatekeepers']];
    }

    /**
     * The application form sends back the file name the photo upload gave it: letters and numbers.
     *
     * Expects: anything that isn't a plain file name is a form error, and nothing is saved.
     */
    #[DataProvider('badPhotoNames')]
    public function test_an_application_needs_a_plain_photo_file_name(mixed $photo): void
    {
        $this->submitApplication($photo)->assertSessionHasErrors('photo');

        $this->assertFalse(User::query()->where('email', 'new@example.com')->exists());
        $this->assertSame(0, FormSubmission::query()->count());
    }

    public static function badPhotoNames(): array
    {
        return [
            'a path' => ['../teams/photo'],
            'a wildcard' => ['[a-z]*'],
            'markup' => ['photo" title="x'],
            'a second line' => ["pho\nto"],
            'a list' => [['photo']],
        ];
    }

    /**
     * Replacing a photo removes the old one's files, to keep the folder tidy.
     *
     * Expects: every size of the member's own old photo is removed. Files that only start with the
     * same name stay.
     */
    public function test_replacing_a_photo_removes_only_that_photos_files(): void
    {
        $member = User::factory()->active()->create(['photo' => 'abc']);
        $own = $this->savePhoto('abc');
        $others = $this->savePhoto('abcdef');

        $this->replacePhoto($member);

        foreach ($own as $file) {
            $this->assertFileDoesNotExist($file);
        }
        foreach ($others as $file) {
            $this->assertFileExists($file);
        }
    }

    /**
     * Records saved before names were checked could hold anything.
     *
     * Expects: a name that is a path or a wildcard removes no files, and the new photo still saves.
     */
    #[DataProvider('unusualSavedNames')]
    public function test_an_unusual_saved_name_removes_nothing(string $name): void
    {
        $member = User::factory()->active()->create(['photo' => $name]);
        $kept = [...$this->savePhoto('abc'), ...$this->savePhoto('abc', 'teams')];

        $this->replacePhoto($member);

        foreach ($kept as $file) {
            $this->assertFileExists($file);
        }
    }

    public static function unusualSavedNames(): array
    {
        return ['a wildcard' => ['[a-z]'], 'a path' => ['../teams/abc']];
    }

    /**
     * Two records can name the same photo.
     *
     * Expects: when one of them gets a new photo, the files stay for the other.
     */
    public function test_a_photo_another_member_still_uses_is_kept(): void
    {
        $member = User::factory()->active()->create(['photo' => 'shared']);
        User::factory()->active()->create(['photo' => 'shared']);
        $files = $this->savePhoto('shared');

        $this->replacePhoto($member);

        foreach ($files as $file) {
            $this->assertFileExists($file);
        }
    }

    /**
     * The profile page builds the photo's address from the saved name.
     *
     * Expects: special characters in the name are escaped, on your own profile and on someone
     * else's (the page has a separate version for each).
     */
    #[DataProvider('profileViewers')]
    public function test_the_profile_page_escapes_the_photo_name(bool $ownProfile): void
    {
        $member = $this->memberWithHistory(['photo' => 'x" title="y']);
        $viewer = $ownProfile ? $member : $this->memberWithHistory();

        $this->actingAs($viewer)->get("/members/{$member->id}/profile")
            ->assertOk()
            ->assertSee('/storage/images/users/x&quot; title=&quot;y-512px.jpeg', false)
            ->assertDontSee('x" title="y', false);
    }

    public static function profileViewers(): array
    {
        return ['your own profile' => [true], "someone else's" => [false]];
    }

    /** An active member with the status history every real member has, which the page shows. */
    private function memberWithHistory(array $attributes = []): User
    {
        $member = User::factory()->active()->create($attributes);
        UserStatus::factory()->create(['user_id' => $member->id]);

        return $member;
    }

    private function replacePhoto(User $member): void
    {
        $name = $this->actingAs($member)
            ->post('/image-crop/users', ['image' => $this->image(), 'photo_type' => 'users', 'id' => $member->id])
            ->assertOk()
            ->json('filename');

        $this->assertSame($name, $member->fresh()->photo);
        $this->assertFileExists("{$this->publicPath}/storage/images/users/{$name}.jpeg");
    }

    /** Puts a file in place for each size of a photo, as an upload does. */
    private function savePhoto(string $name, string $folder = 'users'): array
    {
        return array_map(function (string $ending) use ($name, $folder) {
            $file = "{$this->publicPath}/storage/images/{$folder}/{$name}{$ending}";
            File::put($file, 'photo');

            return $file;
        }, ['.png', '.jpeg', '-512px.jpeg', '-256px.jpeg', '-128px.jpeg']);
    }

    private function submitApplication(mixed $photo): TestResponse
    {
        $this->seed(FormsTableSeeder::class);
        Mail::fake();
        $this->spy(KosBot::class);

        return $this->actingAs(User::factory()->active()->create())->post('/forms/1/save', [
            'form_id' => 1,
            'element-cdf75849-ccb8-4cdf' => 'i',
            'first_name' => 'New',
            'last_name' => 'Person',
            'email' => 'new@example.com',
            'phone' => '(123) 456-7890',
            'address' => '1 Any Street',
            'city' => 'Kitchener',
            'province' => 'ON',
            'postal' => 'A1A 1A1',
            'photo' => $photo,
        ]);
    }

    private function image(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 20));

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}
