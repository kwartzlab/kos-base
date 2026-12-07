<?php

namespace Tests\Feature\Audit;

use App\Models\Authorization;
use App\Models\Gatekeeper;
use App\Models\Role;
use App\Models\User;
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

    private function tool(array $attributes = []): Gatekeeper
    {
        return Gatekeeper::factory()->create(['name' => 'Tool '.uniqid(), 'type' => 'lockout'] + $attributes);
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
