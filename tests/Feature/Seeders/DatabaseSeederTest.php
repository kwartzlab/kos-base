<?php

namespace Tests\Feature\Seeders;

use App\Models\Authentication;
use App\Models\Authorization;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A freshly seeded install has enough data to use the role and gatekeeper pages.
 *
 * Why: the seed left out the date a role was assigned, which crashed the role page, and it had no
 * authorizations, trainers or swipes, so those features could not be tried on a clean install.
 */
final class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The seeded superuser opens each role's edit page.
     *
     * Why: the page shows how long ago each person was given the role, so a role assignment
     * without a date is an error page instead. Only a superuser can open every role: nobody else
     * opens the Superuser role.
     */
    public function test_every_role_page_opens(): void
    {
        $this->seed(DatabaseSeeder::class);
        $superuser = User::query()->where('email', 'superuser-dev@kwartzlab.ca')->firstOrFail();

        foreach (Role::all() as $role) {
            $this->actingAs($superuser)->get("/roles/{$role->id}/edit")->assertOk();
        }
    }

    /**
     * The seeded Board member looks after the seeded tools.
     *
     * Expects: every tool has authorized members to revoke, and the Board member is a trainer who
     * can add someone. At least one tool has swipe history (it can't be deleted) and at least one
     * has none (it can). Swipes belong to a member authorized on that tool, using their own key.
     */
    public function test_tools_have_authorizations_a_trainer_and_some_swipe_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $board = User::query()->where('email', 'bod-dev@kwartzlab.ca')->firstOrFail();
        $tools = Gatekeeper::query()->where('type', 'lockout')->get();

        foreach ($tools as $tool) {
            $this->assertGreaterThan(0, Authorization::query()->where('gatekeeper_id', $tool->id)->count(), $tool->name);
            $this->actingAs($board)->get("/gatekeepers/{$tool->id}/dashboard")->assertOk()->assertSee('Add User');
        }

        $used = $tools->filter(fn ($tool) => Authentication::query()->where('gatekeeper_id', $tool->id)->exists());
        $this->assertGreaterThan(0, $used->count(), 'a tool with history');
        $this->assertLessThan($tools->count(), $used->count(), 'a tool without history');

        foreach (Authentication::all() as $swipe) {
            $this->assertTrue(Authorization::query()->where(['gatekeeper_id' => $swipe->gatekeeper_id, 'user_id' => $swipe->user_id])->exists());
            $this->assertTrue($swipe->user->keys()->where(['id' => $swipe->key_id, 'rfid' => $swipe->rfid])->exists());
        }
    }
}
