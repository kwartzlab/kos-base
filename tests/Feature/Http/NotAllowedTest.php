<?php

namespace Tests\Feature\Http;

use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Pages a member isn't allowed to see answer 403, and the other answers that used to be a blank
 * page: unbuilt pages are gone, and saving a new form goes to the form's own page.
 *
 * Why: these pages used to answer with a blank page (HTTP 200) when the member wasn't allowed,
 * which looks like a broken site rather than a "no". MissingRecordTest covers records that don't
 * exist.
 */
final class NotAllowedTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->team = Team::query()->create(['name' => 'Woodworking', 'description' => '']);
    }

    /**
     * A tool's dashboard is for gatekeeper managers and members of the tool's team.
     *
     * Expects: 403 for a member outside the team, the page for a team member.
     */
    public function test_a_tool_dashboard_is_only_for_its_team(): void
    {
        $tool = Gatekeeper::factory()->create(['team_id' => $this->team->id]);

        $this->actingAs($this->member())->get("/gatekeepers/{$tool->id}/dashboard")->assertForbidden();
        $this->actingAs($this->teamMember())->get("/gatekeepers/{$tool->id}/dashboard")->assertOk();
    }

    /**
     * A team's dashboard is for its members and teams managers.
     *
     * Expects: 403 for a member outside the team, the page for a team member.
     */
    public function test_a_team_dashboard_is_only_for_its_members(): void
    {
        $this->actingAs($this->member())->get("/teams/{$this->team->id}/dashboard")->assertForbidden();
        $this->actingAs($this->teamMember())->get("/teams/{$this->team->id}/dashboard")->assertOk();
    }

    /**
     * A form submission can be seen by the person who submitted it, the member it is about, form
     * managers, and (for an application) anyone while the member is still an applicant.
     *
     * Expects: 403 for another member looking at an active member's submission, and the page for
     * an applicant's. Regression: the check for "is the member an applicant" crashed (500) for
     * anyone who wasn't the submitter, the member or a form manager.
     */
    public function test_a_form_submission_is_only_for_those_allowed_to_see_it(): void
    {
        $active = $this->submissionAbout(User::factory()->active()->create());
        $applicant = $this->submissionAbout(User::factory()->create(['status' => 'applicant']));

        $this->actingAs($this->member())->get("/forms/submission/{$active->id}")->assertForbidden();
        $this->actingAs($this->member())->get("/forms/submission/{$applicant->id}")->assertOk();
    }

    /**
     * Saving a new form goes to the form's own page. It used to go to its edit page, which was
     * never built and showed a blank page.
     */
    public function test_saving_a_new_form_goes_to_the_form(): void
    {
        $response = $this->actingAs($this->superuser())->post('/forms', [
            'name' => 'Tool feedback', 'description' => '', 'status' => 'active', 'special_form' => null,
            'element' => ['b4c1-77aa' => ['type' => 'input', 'label' => 'Which tool?', 'name' => null, 'length' => 100, 'mask' => null]],
        ]);

        $response->assertRedirect('/forms/'.Form::query()->where('name', 'Tool feedback')->value('id'));
    }

    /**
     * Pages that were never built are gone, so they no longer answer with a blank page.
     *
     * Expects: 404 for addresses that no longer exist at all. 405 (Method Not Allowed) for the
     * empty "show" pages whose address still exists for saving changes (PUT).
     */
    public function test_pages_that_were_never_built_are_gone(): void
    {
        $this->actingAs($this->superuser());
        $member = User::factory()->create();

        foreach (['/helpdesk', '/helpdesk/1', '/training', '/training/1', '/forms/1/edit'] as $path) {
            $this->get($path)->assertNotFound();
        }
        foreach (["/members/{$member->id}", "/users/{$member->id}", '/roles/1'] as $path) {
            $this->get($path)->assertMethodNotAllowed();
        }
    }

    /**
     * New members are made through the membership application, not by posting to /users. The
     * action behind that address was removed, but the address was left pointing at it.
     *
     * Expects: 405 (Method Not Allowed) for POST /users, not a server error, and no user is made.
     */
    public function test_posting_to_the_users_list_does_not_make_a_user(): void
    {
        $this->actingAs($this->superuser());
        $before = User::query()->count();

        $this->post('/users', ['first_name' => 'New', 'last_name' => 'Person', 'email' => 'new@example.com'])
            ->assertMethodNotAllowed();
        $this->assertSame($before, User::query()->count());
    }

    /**
     * Removing a member from a role is written to the audit log, as adding them is. It used to be
     * deleted with one SQL statement that the audit log never saw.
     */
    public function test_removing_a_member_from_a_role_is_audited(): void
    {
        config(['audit.console' => true]);
        $this->actingAs($this->superuser());
        $role = Role::query()->create(['name' => 'Bookkeeper', 'description' => '']);
        $member = User::factory()->active()->create();
        $assignment = UserRole::query()->create(['user_id' => $member->id, 'role_id' => $role->id]);

        $this->post("/roles/{$role->id}/remove_user/{$member->id}")->assertRedirect("/roles/{$role->id}/edit");

        $this->assertFalse(UserRole::query()->where('id', $assignment->id)->exists());
        $this->assertTrue(Audit::query()->where(['auditable_type' => UserRole::class, 'auditable_id' => $assignment->id, 'event' => 'deleted'])->exists());
    }

    private function member(): User
    {
        $member = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $member->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);

        return $member;
    }

    private function teamMember(): User
    {
        $member = $this->member();
        TeamAssignment::query()->create(['user_id' => $member->id, 'team_id' => $this->team->id, 'team_role' => 'sme', 'gatekeeper_id' => 0, 'status' => 'active']);

        return $member;
    }

    private function superuser(): User
    {
        $role = Role::query()->find(1) ?? tap(new Role(['name' => 'Superuser', 'description' => '']), function ($role) {
            $role->id = 1;
            $role->save();
        });
        $user = $this->member();
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);

        return $user;
    }

    private function submissionAbout(User $about): FormSubmission
    {
        return FormSubmission::query()->forceCreate([
            'form_id' => 1, 'form_name' => 'Membership Application', 'special_form' => 'new_user_app',
            'submitted_by' => $about->id, 'user_id' => $about->id,
            'submitter_ip' => '192.0.2.1', 'submitter_agent' => 'Mozilla/5.0', 'data' => '{}',
        ]);
    }
}
