<?php

namespace Tests\Feature\Audit;

use App\Models\Authentication;
use App\Models\Authorization;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\TeamAssignment;
use App\Models\User;
use App\Models\UserCert;
use App\Models\UserFlag;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Removing or changing records through the admin pages writes one audit entry per record.
 *
 * Why: the audit log is how the Board answers "who had access, and who changed it". A delete
 * done with one database statement never reaches the audit package, so it left no trace (#159).
 */
final class AuditLogGapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Auditing is off for console commands, and tests run from the console.
        config(['audit.console' => true]);
    }

    /**
     * "Revoke All Access" on a tool's dashboard.
     *
     * Expects: every authorization on that tool is gone, each with its own "deleted" audit entry
     * naming who did it, and the authorizations on other tools are untouched.
     */
    public function test_revoking_all_access_writes_one_audit_entry_per_member(): void
    {
        $admin = $this->superuser();
        $tool = $this->tool();
        $other = $this->tool();
        $auths = collect(range(1, 3))->map(fn () => Authorization::query()->create(['user_id' => $this->member()->id, 'gatekeeper_id' => $tool->id]));
        $kept = Authorization::query()->create(['user_id' => $this->member()->id, 'gatekeeper_id' => $other->id]);

        $this->actingAs($admin)->post("/gatekeepers/{$tool->id}/revoke_all_auth")->assertRedirect("/gatekeepers/{$tool->id}/dashboard");

        $this->assertSame(0, Authorization::query()->where('gatekeeper_id', $tool->id)->count());
        $this->assertTrue($kept->fresh() !== null, 'other tools keep their authorizations');
        foreach ($auths as $auth) {
            $this->assertTrue($this->deletedAudit(Authorization::class, $auth->id)->where('user_id', $admin->id)->exists(), "audit entry for authorization {$auth->id}");
        }
    }

    /**
     * Revoking all access used to be a plain link, so another site could trigger it from a
     * logged-in Board member's browser. It is now a form (POST, with the CSRF token).
     *
     * Expects: a GET answers 405 and removes nothing.
     */
    public function test_revoking_all_access_cannot_be_done_with_a_link(): void
    {
        $tool = $this->tool();
        Authorization::query()->create(['user_id' => $this->member()->id, 'gatekeeper_id' => $tool->id]);

        $this->actingAs($this->superuser())->get("/gatekeepers/{$tool->id}/revoke_all_auth")->assertStatus(405);

        $this->assertSame(1, Authorization::query()->where('gatekeeper_id', $tool->id)->count());
    }

    /**
     * A gatekeeper's swipe history is the record of who used it, so one that has any can only be
     * disabled.
     *
     * Expects: the delete is refused with a message saying to disable it, and the gatekeeper,
     * its history and its authorizations are all still there. The edit page offers no delete
     * button, only the explanation.
     */
    public function test_a_gatekeeper_with_swipe_history_cannot_be_deleted(): void
    {
        $admin = $this->superuser();
        $tool = $this->tool();
        $member = $this->member();
        Authorization::query()->create(['user_id' => $member->id, 'gatekeeper_id' => $tool->id]);
        Authentication::query()->forceCreate(['gatekeeper_id' => $tool->id, 'rfid' => 'fob', 'result' => 'allow', 'user_id' => $member->id]);

        $this->actingAs($admin)->delete("/gatekeepers/{$tool->id}", ['confirm' => 'on'])
            ->assertRedirect("/gatekeepers/{$tool->id}/edit")
            ->assertSessionHas('error', "This gatekeeper has swipe history and can't be deleted. Disable it instead.");

        $this->assertNotNull($tool->fresh());
        $this->assertSame(1, Authentication::query()->where('gatekeeper_id', $tool->id)->count());
        $this->assertSame(1, Authorization::query()->where('gatekeeper_id', $tool->id)->count());
        $this->actingAs($admin)->get("/gatekeepers/{$tool->id}/edit")->assertOk()
            ->assertSee('has swipe history and can')->assertDontSee('Delete Permanently');
    }

    /**
     * A gatekeeper that never had a swipe, such as one created by mistake, can still be deleted.
     *
     * Expects: the gatekeeper, its authorizations and its trainer are gone, each with its own
     * "deleted" audit entry.
     */
    public function test_deleting_a_gatekeeper_without_history_audits_everything_it_removes(): void
    {
        $admin = $this->superuser();
        $tool = $this->tool();
        $auth = Authorization::query()->create(['user_id' => $this->member()->id, 'gatekeeper_id' => $tool->id]);
        $trainer = TeamAssignment::query()->create(['user_id' => $this->member()->id, 'team_id' => 0, 'team_role' => 'trainer', 'gatekeeper_id' => $tool->id, 'status' => 'active']);
        $this->actingAs($admin)->get("/gatekeepers/{$tool->id}/edit")->assertSee('Delete Permanently');

        $this->actingAs($admin)->delete("/gatekeepers/{$tool->id}", ['confirm' => 'on'])->assertRedirect('/gatekeepers');

        $this->assertNull($tool->fresh());
        $this->assertTrue($this->deletedAudit(Gatekeeper::class, $tool->id)->exists(), 'gatekeeper');
        $this->assertTrue($this->deletedAudit(Authorization::class, $auth->id)->exists(), 'authorization');
        $this->assertTrue($this->deletedAudit(TeamAssignment::class, $trainer->id)->exists(), 'trainer');
    }

    /**
     * The gatekeeper admin list shows the ones in use; disabled ones sit in a collapsed section
     * below, where they can still be found and enabled again.
     *
     * Expects: the enabled gatekeeper is in the main table, the disabled one only in the
     * "Disabled (1)" section after it.
     */
    public function test_disabled_gatekeepers_are_listed_separately(): void
    {
        $this->tool(['name' => 'Bandsaw']);
        $this->tool(['name' => 'Old Test Rig', 'status' => 'disabled']);

        $this->actingAs($this->superuser())->get('/gatekeepers')->assertOk()
            ->assertSeeInOrder(['Bandsaw', 'Disabled (1)', 'Old Test Rig']);
    }

    /**
     * Deleting an applicant also deletes their membership application.
     *
     * Expects: both are gone, each with its own "deleted" audit entry.
     */
    public function test_deleting_an_applicant_audits_their_application(): void
    {
        $applicant = User::factory()->create(['status' => 'applicant']);
        $application = FormSubmission::query()->forceCreate([
            'form_id' => 1, 'form_name' => 'Membership Application', 'special_form' => 'new_user_app',
            'submitted_by' => $applicant->id, 'user_id' => $applicant->id,
            'submitter_ip' => '192.0.2.1', 'submitter_agent' => 'Mozilla/5.0', 'data' => '{}',
        ]);

        $this->actingAs($this->superuser())->delete("/users/{$applicant->id}", ['confirm' => 'on'])->assertRedirect('/users');

        $this->assertNull(User::query()->find($applicant->id));
        $this->assertTrue($this->deletedAudit(User::class, $applicant->id)->exists(), 'applicant');
        $this->assertTrue($this->deletedAudit(FormSubmission::class, $application->id)->exists(), 'application');
    }

    /**
     * A user flag (such as "Keys Disabled") can be removed three ways: the switch on a member's
     * admin page, a form that clears it when submitted, and the userflag:remove command.
     *
     * Expects: each removal has its own "deleted" audit entry.
     */
    public function test_removing_a_user_flag_is_audited_every_way(): void
    {
        $member = $this->member();

        $flag = UserFlag::query()->create(['user_id' => $member->id, 'flag' => 'keys_disabled']);
        $this->actingAs($this->superuser())->post("/users/{$member->id}/toggle_flag/keys_disabled")->assertOk();
        $this->assertTrue($this->deletedAudit(UserFlag::class, $flag->id)->exists(), 'admin switch');

        $flag = UserFlag::query()->create(['user_id' => $member->id, 'flag' => 'keys_disabled']);
        $form = Form::query()->forceCreate([
            'name' => 'Safety refresher', 'status' => 'enabled', 'fields' => '{}',
            'actions' => json_encode([['action' => 'userflag_remove', 'value' => 'keys_disabled', 'text' => 'Your keys work again.']]),
        ]);
        $this->actingAs($member)->post("/forms/{$form->id}/save", ['form_id' => $form->id])->assertRedirect();
        $this->assertTrue($this->deletedAudit(UserFlag::class, $flag->id)->exists(), 'form action');

        $flag = UserFlag::query()->create(['user_id' => $member->id, 'flag' => 'keys_disabled']);
        $this->artisan('userflag:remove', ['flag' => 'keys_disabled', '--email' => $member->email])->assertSuccessful();
        $this->assertTrue($this->deletedAudit(UserFlag::class, $flag->id)->exists(), 'userflag:remove');
    }

    /**
     * Saving a profile used to delete every certificate and create them all again, even when
     * nothing changed. Now a certificate of the same type and name is kept and only its expiry
     * date is updated.
     *
     * Expects: saving with nothing changed writes no certificate audit entries. Then, changing
     * one expiry date, dropping one certificate and adding one writes exactly one "updated", one
     * "deleted" and one "created" entry.
     */
    public function test_saving_a_profile_logs_only_the_certificates_that_changed(): void
    {
        $member = $this->member();
        $firstAid = UserCert::query()->forceCreate(['user_id' => $member->id, 'type' => 'firstaid', 'name' => 'Standard First Aid', 'expiry_date' => '2027-05-01']);
        $forklift = UserCert::query()->forceCreate(['user_id' => $member->id, 'type' => 'professional', 'name' => 'Forklift', 'expiry_date' => '2026-12-31']);
        $profile = ['email' => $member->email, 'address' => '1 New Street', 'city' => 'Waterloo', 'province' => 'ON', 'postal' => 'N2L 1A1'];
        $certAudits = fn () => Audit::query()->where('auditable_type', UserCert::class)->orderBy('id')->get(['event', 'auditable_id']);
        $before = $certAudits()->count();

        $this->actingAs($member)->put("/members/{$member->id}", $profile + ['certs' => [
            'a' => ['type' => 'firstaid', 'name' => 'Standard First Aid', 'expiry_date' => '2027-05-01'],
            'b' => ['type' => 'professional', 'name' => 'Forklift', 'expiry_date' => '2026-12-31'],
        ]])->assertRedirect();
        $this->assertSame($before, $certAudits()->count(), 'nothing changed, nothing logged');

        $this->actingAs($member)->put("/members/{$member->id}", $profile + ['certs' => [
            'a' => ['type' => 'firstaid', 'name' => 'Standard First Aid', 'expiry_date' => '2030-05-01'],
            'c' => ['type' => 'healthsafety', 'name' => 'WHMIS', 'expiry_date' => null],
        ]])->assertRedirect();

        $new = $certAudits()->slice($before)->map(fn ($a) => $a->event.':'.$a->auditable_id)->sort()->values()->all();
        $whmis = UserCert::query()->where('name', 'WHMIS')->value('id');
        $this->assertEqualsCanonicalizing(["updated:{$firstAid->id}", "deleted:{$forklift->id}", "created:{$whmis}"], $new);
        $this->assertSame('2030-05-01', (string) $firstAid->fresh()->expiry_date);
    }

    /**
     * Saving a role used to delete every permission and create them all again. Now only the
     * permissions that were ticked or unticked change, and deleting a role audits each of its
     * permissions.
     *
     * Expects: one "deleted" entry for the unticked permission and one "created" entry for the
     * newly ticked one, none for the one left alone; then, deleting the role, a "deleted" entry
     * for each remaining permission and the role.
     */
    public function test_saving_a_role_logs_only_the_permissions_that_changed(): void
    {
        $admin = $this->superuser();
        $role = Role::query()->create(['name' => 'Bookkeeper', 'description' => '']);
        $reports = RolePermission::query()->create(['role_id' => $role->id, 'object' => 'reports', 'operation' => 'manage']);
        $users = RolePermission::query()->create(['role_id' => $role->id, 'object' => 'users', 'operation' => 'manage']);
        $before = Audit::query()->where('auditable_type', RolePermission::class)->count();

        $this->actingAs($admin)->put("/roles/{$role->id}", ['name' => 'Bookkeeper', 'description' => '', 'acl-attributes' => [
            "{'reports':'manage'}", "{'gatekeepers':'manage'}",
        ]])->assertRedirect();

        $events = Audit::query()->where('auditable_type', RolePermission::class)->orderBy('id')->get()->slice($before)
            ->map(fn ($a) => $a->event.':'.$a->auditable_id)->values()->all();
        $gatekeepers = RolePermission::query()->where(['role_id' => $role->id, 'object' => 'gatekeepers'])->value('id');
        $this->assertEqualsCanonicalizing(["deleted:{$users->id}", "created:{$gatekeepers}"], $events);
        $this->assertNotNull($reports->fresh(), 'the permission left alone is the same record');

        $this->actingAs($admin)->delete("/roles/{$role->id}", ['confirm' => 'on'])->assertRedirect('/roles');

        $this->assertTrue($this->deletedAudit(RolePermission::class, $reports->id)->exists());
        $this->assertTrue($this->deletedAudit(RolePermission::class, $gatekeepers)->exists());
        $this->assertTrue($this->deletedAudit(Role::class, $role->id)->exists());
    }

    private function tool(array $attributes = []): Gatekeeper
    {
        return Gatekeeper::factory()->create($attributes + ['name' => 'Tool '.uniqid(), 'type' => 'lockout']);
    }

    private function deletedAudit(string $type, int $id)
    {
        return Audit::query()->where(['auditable_type' => $type, 'auditable_id' => $id, 'event' => 'deleted']);
    }

    /** An active member with the status history every real member has, and no roles. */
    private function member(): User
    {
        $user = User::factory()->active()->create();
        UserStatus::query()->create(['user_id' => $user->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);

        return $user;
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
}
