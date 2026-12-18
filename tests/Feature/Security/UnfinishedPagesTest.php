<?php

namespace Tests\Feature\Security;

use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\TeamRequest;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages that were unfinished or failed.
 *
 *  1. Training requests. Members asking for and cancelling training is turned off until it is
 *     finished; trainers still work through the requests already in the database.
 *  2. Team pages. A trainer or maintainer role for the whole team (not one tool) shows on the team
 *     pages like any other role.
 */
final class UnfinishedPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Role id 1 is the superuser role; claim it so the roles these tests create never get it.
        $role = new Role(['name' => 'Superuser', 'description' => '']);
        $role->id = 1;
        $role->save();
    }

    /**
     * Expects: the member pages for asking for training are gone (404) and no request is made.
     */
    public function test_members_can_no_longer_ask_for_training(): void
    {
        $tool = $this->tool();

        $this->actingAs($this->member())->get('/teams/training')->assertNotFound();
        $this->actingAs($this->member())->get("/teams/training_request/{$tool->id}")->assertNotFound();

        $this->assertSame(0, TeamRequest::query()->count());
    }

    /**
     * Expects: a member can't cancel a request already in the database; it stays open for the
     * trainers.
     */
    public function test_a_member_can_no_longer_cancel_their_own_request(): void
    {
        $member = $this->member();
        $tool = $this->tool();
        $request = TeamRequest::query()->create(['user_id' => $member->id, 'team_id' => $tool->team_id, 'gatekeeper_id' => $tool->id, 'request_type' => 'training', 'status' => 'new']);

        $this->actingAs($member)->get("/teams/training_cancel/{$request->id}")->assertJson(['status' => 'error']);

        $this->assertSame('new', $request->fresh()->status);
    }

    /**
     * Some maintainer and trainer roles belong to the whole team rather than one tool (no tool
     * on the assignment). The team pages name the tool next to these roles, so they must cope
     * with there being none.
     *
     * Expects: the Teams page, the team's dashboard and the team manager's list of pending
     * assignments all load, and show the role.
     */
    public function test_team_pages_load_with_a_role_for_the_whole_team(): void
    {
        $team = Team::create(['name' => 'Woodshop', 'description' => 'Wood tools']);
        $maintainer = $this->member();
        TeamAssignment::query()->create(['user_id' => $maintainer->id, 'team_id' => $team->id, 'team_role' => 'maintainer', 'gatekeeper_id' => 0, 'status' => 'active']);
        TeamAssignment::query()->create(['user_id' => $this->member()->id, 'team_id' => $team->id, 'team_role' => 'trainer', 'gatekeeper_id' => 0, 'status' => 'new']);

        $this->actingAs($maintainer)->get('/teams')->assertOk()->assertSee('Woodshop');
        $this->actingAs($maintainer)->get("/teams/{$team->id}/dashboard")->assertOk();
        $this->actingAs($this->member([['teams', 'manage']]))->get('/teams/manage')->assertOk();
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $permissions  [object, operation] pairs granted through one role.
     */
    private function member(array $permissions = [], string $status = UserStatus::STATUS_ACTIVE): User
    {
        $user = User::factory()->create(['status' => $status]);
        // Everyone was active once; the profile header shows the date they joined.
        UserStatus::query()->create(['user_id' => $user->id, 'status' => 'active', 'updated_by' => 0, 'created_at' => now()->subYear()]);
        if ($status !== UserStatus::STATUS_ACTIVE) {
            UserStatus::query()->create(['user_id' => $user->id, 'status' => $status, 'updated_by' => 0, 'created_at' => now()->subMonth()]);
        }

        if ($permissions) {
            UserRole::query()->create(['user_id' => $user->id, 'role_id' => $this->role('role-'.$user->id, $permissions)->id]);
        }

        return $user;
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $permissions
     */
    private function role(string $name, array $permissions): Role
    {
        $role = Role::query()->create(['name' => $name, 'description' => '']);
        foreach ($permissions as [$object, $operation]) {
            RolePermission::query()->create(['role_id' => $role->id, 'object' => $object, 'operation' => $operation]);
        }

        return $role;
    }

    private function tool(): Gatekeeper
    {
        return Gatekeeper::factory()->create(['team_id' => Team::create(['name' => 'Woodshop', 'description' => 'Wood tools'])->id]);
    }
}
