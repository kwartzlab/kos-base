<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\AuditRedacted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Password hashes and the audit log: the log records that a password changed but never the hash,
 * logging in never rewrites a stored hash, and audit:redact-passwords removes the hashes that
 * older entries hold.
 *
 * Why: a hash in the audit log can be cracked offline, guess by guess, and the log is kept
 * forever. Laravel 13 would otherwise rehash every member's password at their first login after
 * the upgrade (production's hashes are bcrypt cost 10; new ones are cost 12), writing both hashes
 * of every member into the log.
 */
final class PasswordAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Auditing is off for console commands, and tests run from the console.
        config(['audit.console' => true]);
    }

    /**
     * Expects: a password change writes an "updated" entry with [redacted] as the old and new
     * value, and no hash anywhere in the entry.
     */
    public function test_a_password_change_is_audited_without_the_hash(): void
    {
        $member = User::factory()->create();

        $member->update(['password' => bcrypt('a-new-password')]);

        $audit = Audit::query()->where('auditable_id', $member->id)->where('event', 'updated')->firstOrFail();
        $this->assertSame(['password' => AuditRedacted::MARKER], $audit->old_values);
        $this->assertSame(['password' => AuditRedacted::MARKER], $audit->new_values);
        $this->assertStringNotContainsString('$2y$', json_encode([$audit->old_values, $audit->new_values]));
    }

    /**
     * Expects: the "created" entry for a new member has [redacted] for the password, and their
     * other details as usual.
     */
    public function test_a_new_member_is_audited_without_the_hash(): void
    {
        $member = User::factory()->create(['city' => 'Guelph']);

        $audit = Audit::query()->where('auditable_id', $member->id)->where('event', 'created')->firstOrFail();
        $this->assertSame(AuditRedacted::MARKER, $audit->new_values['password']);
        $this->assertSame('Guelph', $audit->new_values['city']);
    }

    /**
     * A member whose password was hashed with production's older settings (bcrypt cost 10) can
     * still log in, and logging in leaves their hash and the audit log alone.
     *
     * Expects: the login works, the stored hash is unchanged, and no "updated" entry is written.
     */
    public function test_logging_in_with_an_older_hash_does_not_rehash_it(): void
    {
        $old = password_hash('their-password', PASSWORD_BCRYPT, ['cost' => 10]);
        $member = User::factory()->create(['password' => $old]);

        $this->assertTrue(Auth::attempt(['email' => $member->email, 'password' => 'their-password']));

        $this->assertSame($old, $member->fresh()->password);
        $this->assertFalse(Audit::query()->where('auditable_id', $member->id)->where('event', 'updated')->exists());
    }

    /**
     * Without --force the command only counts: nothing changes, and it says how to go on.
     */
    public function test_the_cleanup_only_counts_without_force(): void
    {
        $ids = $this->olderEntries();

        $this->artisan('audit:redact-passwords')
            ->expectsOutputToContain('3 audit entries hold 4 password hashes.')
            ->expectsOutputToContain('Nothing was changed.')
            ->assertExitCode(0);

        $this->assertStringContainsString('$2y$10$', DB::table('audits')->where('id', $ids['updated'])->value('old_values'));
    }

    /**
     * With --force every hash becomes [redacted], and nothing else in the entries changes: other
     * fields, entries without a password, and entries already redacted stay as they were. It
     * prints counts only, never a hash or a member's details.
     */
    public function test_the_cleanup_redacts_every_hash_and_nothing_else(): void
    {
        $ids = $this->olderEntries();
        $untouched = DB::table('audits')->whereIn('id', [$ids['city'], $ids['redacted']])->orderBy('id')->get()->toArray();

        $this->artisan('audit:redact-passwords', ['--force' => true])
            ->expectsOutputToContain('Done: 4 password hashes in 3 audit entries are now [redacted].')
            ->doesntExpectOutputToContain('$2y$')
            ->doesntExpectOutputToContain('pat.lee')
            ->assertExitCode(0);

        $this->assertSame(
            ['password' => AuditRedacted::MARKER, 'city' => 'Kitchener'],
            json_decode(DB::table('audits')->where('id', $ids['updated'])->value('old_values'), true)
        );
        $this->assertSame(
            ['password' => AuditRedacted::MARKER, 'city' => 'Waterloo'],
            json_decode(DB::table('audits')->where('id', $ids['updated'])->value('new_values'), true)
        );
        $created = json_decode(DB::table('audits')->where('id', $ids['created'])->value('new_values'), true);
        $this->assertSame(AuditRedacted::MARKER, $created['password']);
        $this->assertSame('pat.lee@mail.test', $created['email']);
        $legacy = json_decode(DB::table('audits')->where('id', $ids['legacy'])->value('new_values'), true);
        $this->assertSame(AuditRedacted::MARKER, $legacy['password']);
        $this->assertEquals($untouched, DB::table('audits')->whereIn('id', [$ids['city'], $ids['redacted']])->orderBy('id')->get()->toArray());
        $this->assertSame(0, DB::table('audits')->where('old_values', 'like', '%$2y$%')->orWhere('new_values', 'like', '%$2y$%')->count());
    }

    /**
     * Running it again finds nothing to do.
     */
    public function test_the_cleanup_runs_once(): void
    {
        $this->olderEntries();
        $this->artisan('audit:redact-passwords', ['--force' => true])->assertExitCode(0);

        $this->artisan('audit:redact-passwords', ['--force' => true])
            ->expectsOutputToContain('No audit entries hold a password hash.')
            ->assertExitCode(0);
    }

    /**
     * Audit entries as older versions of kOS wrote them, straight into the table: a password
     * change with another field, a new member, an entry from before the models moved to
     * App\Models, one with no password, and one already redacted.
     *
     * @return array<string, int> what each entry is => its id
     */
    private function olderEntries(): array
    {
        $hash = fn ($s) => '$2y$10$'.str_repeat($s, 53);
        $entry = fn (string $type, string $event, array $old, array $new) => DB::table('audits')->insertGetId([
            'event' => $event, 'auditable_id' => 1, 'auditable_type' => $type,
            'old_values' => json_encode($old), 'new_values' => json_encode($new),
            'created_at' => '2024-05-01 10:00:00', 'updated_at' => '2024-05-01 10:00:00',
        ]);

        return [
            'updated' => $entry(User::class, 'updated', ['password' => $hash('a'), 'city' => 'Kitchener'], ['password' => $hash('b'), 'city' => 'Waterloo']),
            'created' => $entry(User::class, 'created', [], ['email' => 'pat.lee@mail.test', 'password' => $hash('c')]),
            'legacy' => $entry('App\User', 'created', [], ['email' => 'sam.ode@mail.test', 'password' => $hash('d')]),
            'city' => $entry(User::class, 'updated', ['city' => 'Guelph'], ['city' => 'Elmira']),
            'redacted' => $entry(User::class, 'updated', ['password' => AuditRedacted::MARKER], ['password' => AuditRedacted::MARKER]),
        ];
    }
}
