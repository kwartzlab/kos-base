<?php

namespace Tests\Feature\Http;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Every page and action that names a record by id answers 404 when the record doesn't exist or
 * the id isn't a number.
 *
 * Why: these used to answer with a blank page (HTTP 200) or a server error (500), which hides the
 * mistake from the person and from monitoring. Reading the app's own route list, instead of
 * keeping a list here, means a new route that forgets this is caught automatically.
 *
 * Logged in as a superuser, so no permission check stands in the way: the answer comes from the
 * missing record. Permissions are tested in PermissionsTest and ActionPermissionsTest.
 */
final class MissingRecordTest extends TestCase
{
    use RefreshDatabase;

    /** Route parameters that are not record ids. */
    private const NOT_IDS = ['filter', 'flag', 'photo_type', 'request_action', 'request_type', 'token'];

    /** Routes where a missing record is not an error, with the reason. */
    private const EXCEPTIONS = [
        // The id is optional and only picks whose photo to crop; the page itself always exists.
        'image-crop/{photo_type?}/{id?}' => 'optional',
    ];

    private User $superuser;

    protected function setUp(): void
    {
        parent::setUp();

        $role = new Role(['name' => 'Superuser', 'description' => '']);
        $role->id = 1;
        $role->save();
        $this->superuser = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $this->superuser->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);
        UserRole::query()->create(['user_id' => $this->superuser->id, 'role_id' => $role->id]);
    }

    /**
     * Expects: 404 for every web route and method that takes an id, called with an id that
     * doesn't exist. The failure message lists each route that answered anything else.
     */
    public function test_a_missing_record_is_not_found(): void
    {
        $this->assertEveryRouteAnswers404('999999');
    }

    /**
     * Expects: 404 for the same routes called with an id that isn't a number, such as /users/abc.
     */
    public function test_an_id_that_is_not_a_number_is_not_found(): void
    {
        $this->assertEveryRouteAnswers404('abc');
    }

    /**
     * The membership application opens the photo page as /image-crop/users/new, because the
     * applicant has no record yet.
     *
     * Why: the rule that ids must be numbers turned that address into a 404, so no application
     * could be finished (a photo is required).
     *
     * Expects: the photo page loads for "new" and for a number; any other word is still 404.
     */
    public function test_the_application_photo_page_accepts_new(): void
    {
        $member = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $member->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);
        $this->actingAs($member);

        $this->get('/image-crop/users/new')->assertOk();
        $this->get("/image-crop/users/{$member->id}")->assertOk();
        $this->get('/image-crop/users/abc')->assertNotFound();
    }

    private function assertEveryRouteAnswers404(string $id): void
    {
        $wrong = [];
        $checked = 0;
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (str_starts_with($uri, 'api/') || str_starts_with($uri, 'dev/') || isset(self::EXCEPTIONS[$uri])) {
                continue;
            }
            preg_match_all('/\{(\w+)\??\}/', $uri, $params);
            $ids = array_diff($params[1], self::NOT_IDS);
            if ($ids === []) {
                continue;
            }
            $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => in_array($m[1], self::NOT_IDS) ? 'training' : $id, $uri);
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $checked++;
                $status = $this->actingAs($this->superuser)->call($method, $path)->getStatusCode();
                if ($status !== 404) {
                    $wrong[] = "$method $path: $status";
                }
            }
        }

        $this->assertGreaterThan(40, $checked, 'Expected to find the routes that take an id.');
        $this->assertSame([], $wrong, 'Routes that did not answer 404 for a missing record');
    }
}
