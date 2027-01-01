<?php

namespace Tests\Feature\Console;

use App\Mail\MemberApp;
use App\Mail\RecentMembers;
use App\Models\FormSubmission;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Commands exit with a failure code when they fail, so cron and monitoring can see it.
 *
 * Why: these commands printed an error and then exited 0 (success), or crashed partway. A
 * scheduled job that fails quietly is only noticed when someone misses its result.
 */
final class CommandExitCodesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Each command, given something it cannot do, prints why and exits with failure (1).
     *
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function provideFailures(): array
    {
        return [
            'thumbnails: unknown image type' => ['generate:thumbnails', ['--type' => 'posters'], 'No valid image type specified'],
            'flag list: unknown member' => ['userflag:list', ['--email' => 'nobody@mail.test'], 'No user found'],
            'flag set: unknown member' => ['userflag:set', ['flag' => 'keys_disabled', '--email' => 'nobody@mail.test'], 'No user found'],
            'flag set: unknown flag' => ['userflag:set', ['flag' => 'no_such_flag'], 'Unknown user flag'],
            'flag remove: unknown member' => ['userflag:remove', ['flag' => 'keys_disabled', '--email' => 'nobody@mail.test'], 'No user found'],
            'flag remove: unknown flag' => ['userflag:remove', ['flag' => 'no_such_flag'], 'Unknown user flag'],
            'resend application: no email given' => ['email:memberapp', [], 'No member email address specified'],
            'resend application: unknown member' => ['email:memberapp', ['--email' => 'nobody@mail.test'], 'No member found'],
            'resend confirmation: no email given' => ['email:memberappconfirmation', [], 'No member email address specified'],
            'resend confirmation: unknown member' => ['email:memberappconfirmation', ['--email' => 'nobody@mail.test'], 'No member found'],
        ];
    }

    #[DataProvider('provideFailures')]
    public function test_a_command_that_cannot_do_its_job_fails(string $command, array $arguments, string $message): void
    {
        $this->artisan($command, $arguments)->expectsOutputToContain($message)->assertFailed();
    }

    /**
     * The same commands still succeed when they can do their job.
     *
     * Expects: setting, listing and removing a flag for a member exit 0.
     */
    public function test_the_flag_commands_succeed_for_a_known_member(): void
    {
        $member = User::factory()->create();

        $this->artisan('userflag:set', ['flag' => 'keys_disabled', '--email' => $member->email])->assertSuccessful();
        $this->artisan('userflag:list', ['--email' => $member->email])->expectsOutputToContain('keys_disabled')->assertSuccessful();
        $this->artisan('userflag:remove', ['flag' => 'keys_disabled', '--email' => $member->email])->assertSuccessful();
        $this->assertSame(0, $member->flags()->count());
    }

    /**
     * generate:userstatus builds the status history from scratch, so it refuses to run when there
     * is one already.
     *
     * Expects: failure, and no status rows added.
     */
    public function test_generating_statuses_fails_when_there_are_some_already(): void
    {
        $member = User::factory()->create();
        UserStatus::query()->create(['user_id' => $member->id, 'status' => 'active', 'updated_by' => 0]);

        $this->artisan('generate:userstatus')->expectsOutputToContain('not empty')->assertFailed();
        $this->assertSame(1, UserStatus::query()->count());
    }

    /**
     * A member who is not an applicant but has no admission date can't be given a full history.
     * The other members are still processed, and the command reports the problem.
     *
     * Expects: failure, with the member named, and the other member's history written.
     */
    public function test_generating_statuses_reports_a_member_without_an_admission_date(): void
    {
        User::factory()->create(['status' => 'active', 'first_name' => 'Undated', 'first_preferred' => 'Undated', 'date_applied' => null, 'date_admitted' => null]);
        $fine = User::factory()->create(['status' => 'active', 'date_applied' => '2020-01-01', 'date_admitted' => '2020-02-01']);

        $this->artisan('generate:userstatus')->expectsOutputToContain('No date admitted for Undated')->assertFailed();
        $this->assertSame(2, UserStatus::query()->where('user_id', $fine->id)->count());
    }

    /**
     * generate:thumbnails carries on past a member whose photo file is missing, and reports it.
     *
     * Expects: failure, naming the missing photo.
     */
    public function test_regenerating_thumbnails_reports_a_missing_photo(): void
    {
        User::factory()->create(['photo' => 'no-such-photo']);

        $this->artisan('generate:thumbnails', ['--type' => 'users'])->expectsOutputToContain('Could not find image - no-such-photo')->assertFailed();
    }

    /**
     * Without a configured recipient the monthly visits email has nowhere to go.
     *
     * Expects: failure, and nothing sent.
     */
    public function test_the_visits_email_fails_without_a_recipient(): void
    {
        Mail::fake();
        config(['kwartzlabos.membership_app.admin.to' => null]);

        $this->artisan('generate:recentmembersemail')->expectsOutputToContain('No recipient is configured')->assertFailed();
        Mail::assertNothingSent();
        $this->assertFalse(RecentMembers::canBeSent());
    }

    /**
     * Resending an application needs an application to resend.
     *
     * Expects: failure for a member who never applied, for both resend commands.
     */
    public function test_resending_fails_for_a_member_without_an_application(): void
    {
        $member = User::factory()->create();

        $this->artisan('email:memberapp', ['--email' => $member->email])->expectsOutputToContain('No membership application found')->assertFailed();
        $this->artisan('email:memberappconfirmation', ['--email' => $member->email])->expectsOutputToContain('No membership application found')->assertFailed();
    }

    /**
     * Resending an application, with no address configured for one copy and none given with
     * --recipient, sends nothing and fails. With --recipient, both copies go to that address.
     */
    public function test_resending_an_application_needs_somewhere_to_send_it(): void
    {
        Mail::fake();
        $member = User::factory()->create();
        FormSubmission::query()->forceCreate([
            'form_id' => 1, 'form_name' => 'Membership Application', 'special_form' => 'new_user_app',
            'submitted_by' => $member->id, 'user_id' => $member->id,
            'submitter_ip' => '192.0.2.1', 'submitter_agent' => 'Mozilla/5.0', 'data' => '{}',
        ]);
        config(['kwartzlabos.membership_app.admin.to' => null, 'kwartzlabos.membership_app.members.to' => 'members@example.org']);

        $this->artisan('email:memberapp', ['--email' => $member->email])->expectsOutputToContain('No address is configured for the admin copy')->assertFailed();
        Mail::assertNothingQueued();

        $this->artisan('email:memberapp', ['--email' => $member->email, '--recipient' => 'board@mail.test'])->assertSuccessful();
        Mail::assertQueued(MemberApp::class, 2);
    }
}
