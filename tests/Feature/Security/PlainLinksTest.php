<?php

namespace Tests\Feature\Security;

use App\Models\Gatekeeper;
use App\Models\Key;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\TeamRequest;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What this file guards: opening an address never changes anything.
 *
 * A browser opens a link without asking: when a page elsewhere contains it, or to load a page
 * early. Laravel checks that a request really came from a kOS page only for a form that posts. So
 * deleting a fob, switching a member flag, removing someone from a role and cancelling a training
 * request are all posted.
 *
 * All people here are made up.
 */
final class PlainLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Key $key;

    private Role $role;

    private TeamRequest $request;

    protected function setUp(): void
    {
        parent::setUp();

        // role 1 is the superuser role, so it must be the first one
        $superuser = new Role(['name' => 'Superuser', 'description' => '']);
        $superuser->id = 1;
        $superuser->save();

        $this->admin = $this->person();
        $this->member = $this->person();
        UserRole::query()->create(['user_id' => $this->admin->id, 'role_id' => 1]);

        $this->key = Key::query()->create(['user_id' => $this->member->id, 'rfid' => md5('a-fob'), 'description' => '']);
        $this->role = Role::query()->create(['name' => 'Bookkeeper', 'description' => '']);
        UserRole::query()->create(['user_id' => $this->member->id, 'role_id' => $this->role->id]);

        $team = Team::query()->create(['name' => 'Wood', 'description' => '']);
        $tool = Gatekeeper::factory()->create(['team_id' => $team->id]);
        TeamAssignment::query()->create(['user_id' => $this->admin->id, 'team_id' => $team->id, 'gatekeeper_id' => $tool->id, 'team_role' => 'trainer', 'status' => 'active']);
        $this->request = TeamRequest::query()->create(['user_id' => $this->member->id, 'team_id' => $team->id, 'gatekeeper_id' => $tool->id, 'request_type' => 'training', 'status' => 'new']);
    }

    /**
     * The person with every permission opens each of the four addresses as a link.
     *
     * Expects: kOS refuses each one (405, method not allowed) and nothing changes.
     */
    public function test_opening_one_of_these_addresses_changes_nothing(): void
    {
        foreach ($this->addresses() as $address) {
            $this->actingAs($this->admin)->get($address)->assertMethodNotAllowed();
        }

        $this->assertSame([false, false, false, false], $this->changes());
    }

    /**
     * The same person uses the buttons, which post the same addresses.
     *
     * Expects: the fob is gone, the flag is on, the member is out of the role and the training
     * request is cancelled.
     */
    public function test_posting_them_does_the_work(): void
    {
        foreach ($this->addresses() as $address) {
            $this->assertLessThan(400, $this->actingAs($this->admin)->post($address)->status(), $address);
        }

        $this->assertSame([true, true, true, true], $this->changes());
    }

    /**
     * The buttons on the member page and the role page have to post too, or they stop working.
     *
     * Expects: each is a form that posts, with the token Laravel checks, and no link to the
     * address is left. The flag switch posts from the page's script.
     */
    public function test_the_buttons_are_forms(): void
    {
        $pages = [
            "/users/{$this->member->id}/edit" => "/users/{$this->member->id}/destroy_key/{$this->key->id}",
            "/roles/{$this->role->id}/edit" => "/roles/{$this->role->id}/remove_user/{$this->member->id}",
        ];

        foreach ($pages as $page => $address) {
            $html = $this->actingAs($this->admin)->get($page)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('#<form method="post" action="'.$address.'"[^>]*>\s*<input type="hidden" name="_token"#', $html);
            $this->assertStringNotContainsString('href="'.$address, $html);
        }
    }

    /** @return array<int, string> */
    private function addresses(): array
    {
        return [
            "/users/{$this->member->id}/destroy_key/{$this->key->id}",
            "/users/{$this->member->id}/toggle_flag/keys_disabled",
            "/roles/{$this->role->id}/remove_user/{$this->member->id}",
            "/teams/training_cancel/{$this->request->id}",
        ];
    }

    /** @return array<int, bool> whether each of the four has changed something, in the same order */
    private function changes(): array
    {
        return [
            $this->key->fresh() === null,
            $this->member->flags()->where('flag', 'keys_disabled')->exists(),
            ! $this->member->has_role($this->role->id),
            $this->request->fresh()->status === 'cancelled',
        ];
    }

    private function person(): User
    {
        $user = User::factory()->create(['status' => UserStatus::STATUS_ACTIVE]);
        UserStatus::query()->create(['user_id' => $user->id, 'status' => 'active', 'updated_by' => 0]);

        return $user;
    }
}
