<?php

namespace Tests\Feature\Security;

use App\Mail\MemberApp;
use App\Mail\MemberAppInterviewConfirmation;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Gatekeeper;
use App\Models\Key;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Team;
use App\Models\TeamAssignment;
use App\Models\TeamRequest;
use App\Models\User;
use App\Models\UserFlag;
use App\Models\UserRole;
use App\Models\UserSocial;
use App\Models\UserStatus;
use App\Services\Slack\KosBot;
use Database\Seeders\FormsTableSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rules checked before the move to the new production server.
 *
 *  1. Roles. Only a superuser opens or changes the Superuser role. Nobody else adds themselves
 *     to a role or changes a role they hold.
 *  2. Password reset. The reset page gives the same answer whether or not an email address has
 *     an account.
 *  3. Email lookup. While the membership application is filled in, kOS says only whether an
 *     email or name is already in use, and which record a returning former member re-uses.
 *  4. Member directory and profiles. Members see each other's names, photos and teams, not email
 *     addresses, and only for the people in the directory.
 *  5. Status order. When two status changes share an effective date, the one entered last counts.
 *  6. Host name. kOS answers only to its own host names, so links in emails always point to it.
 *  7. Training requests. Members asking for and cancelling training is turned off until it is
 *     finished; trainers still work through the requests already in the database.
 *  8. Member numbers. A new applicant gets a member number nobody else has.
 *  9. Kiosk sign-in. A fob signs in at the kiosk only for an active member whose keys aren't
 *     disabled, and the kiosk limits how many fobs can be tried in a minute.
 * 10. Text members type in is shown as text. A name on the kiosk and a Facebook link on a
 *     profile can't carry a script.
 * 11. Mailing lists. The Board and members list addresses come from the server's settings, so a
 *     test or staging copy without them never mails the real lists.
 * 12. Proxies. Behind a proxy that handles HTTPS, kOS believes the proxy's "this was HTTPS"
 *     header only from the proxy addresses listed in TRUSTED_PROXIES.
 * 13. Team pages. A trainer or maintainer role for the whole team (not one tool) shows on the
 *     team pages like any other role. Saving the team edit page changes only the roles of the
 *     people it lists (active members).
 * 14. Forms. A disabled form can't be opened or submitted, and the forms list has no Edit link
 *     to a page that doesn't exist.
 */
final class LaunchFixesTest extends TestCase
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

    /*
     * 1. Roles
     */

    /**
     * A role manager adding themselves to a role would give themselves whatever that role allows.
     *
     * Expects: 403, and no new role assignment.
     */
    public function test_a_role_manager_cannot_add_themselves_to_a_role(): void
    {
        $manager = $this->member([['roles', 'manage']]);
        $board = $this->role('Board', [['users', 'manage']]);

        $this->actingAs($manager)->post("/roles/{$board->id}/add_user", ['assign-user' => $manager->id])->assertForbidden();

        $this->assertFalse(UserRole::query()->where(['user_id' => $manager->id, 'role_id' => $board->id])->exists());
    }

    /**
     * The Superuser role passes every permission check, so only a superuser may change who has it
     * or open it.
     *
     * Expects: 403 for opening, saving, adding someone to and removing someone from role 1, and
     * nothing changes.
     */
    public function test_a_role_manager_cannot_touch_the_superuser_role(): void
    {
        $manager = $this->member([['roles', 'manage']]);
        $other = $this->member();
        $superuser = $this->superuser();
        $this->superuser();

        $this->actingAs($manager)->get('/roles/1/edit')->assertForbidden();
        $this->actingAs($manager)->put('/roles/1', ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($manager)->post('/roles/1/add_user', ['assign-user' => $other->id])->assertForbidden();
        $this->actingAs($manager)->get("/roles/1/remove_user/{$superuser->id}")->assertForbidden();

        $this->assertSame('Superuser', Role::query()->find(1)->name);
        $this->assertFalse(UserRole::query()->where(['user_id' => $other->id, 'role_id' => 1])->exists());
        $this->assertTrue(UserRole::query()->where(['user_id' => $superuser->id, 'role_id' => 1])->exists());
    }

    /**
     * Changing the permissions of a role you hold is the same as granting them to yourself.
     *
     * Expects: 403, and the role keeps only the permissions it had.
     */
    public function test_a_role_manager_cannot_change_a_role_they_hold(): void
    {
        $manager = $this->member([['roles', 'manage']]);
        $own = UserRole::query()->where('user_id', $manager->id)->first()->role_id;

        $this->actingAs($manager)->put("/roles/{$own}", [
            'name' => 'Role managers',
            'acl-attributes' => ["{'roles':'manage'}", "{'users':'manage'}"],
        ])->assertForbidden();

        $this->assertFalse(RolePermission::query()->where(['role_id' => $own, 'object' => 'users'])->exists());
    }

    /**
     * Guards against locking role managers out of their real job.
     *
     * Expects: a role manager can add another member to an ordinary role and change a role they
     * don't hold.
     */
    public function test_a_role_manager_can_still_manage_other_peoples_roles(): void
    {
        $manager = $this->member([['roles', 'manage']]);
        $other = $this->member();
        $trainers = $this->role('Trainer coordinators', [['teams', 'manage']]);

        $this->actingAs($manager)->post("/roles/{$trainers->id}/add_user", ['assign-user' => $other->id])->assertRedirect("/roles/{$trainers->id}/edit");
        $this->actingAs($manager)->put("/roles/{$trainers->id}", ['name' => 'Training leads', 'acl-attributes' => ["{'teams':'manage'}"]])->assertRedirect("/roles/{$trainers->id}/edit");

        $this->assertTrue(UserRole::query()->where(['user_id' => $other->id, 'role_id' => $trainers->id])->exists());
        $this->assertSame('Training leads', $trainers->fresh()->name);
    }

    /**
     * A superuser can still manage the Superuser role, including adding a second superuser.
     *
     * Expects: the page opens and the new superuser is added.
     */
    public function test_a_superuser_can_still_manage_the_superuser_role(): void
    {
        $superuser = $this->superuser();
        $other = $this->member();

        $this->actingAs($superuser)->get('/roles/1/edit')->assertOk();
        $this->actingAs($superuser)->post('/roles/1/add_user', ['assign-user' => $other->id])->assertRedirect('/roles/1/edit');

        $this->assertTrue(UserRole::query()->where(['user_id' => $other->id, 'role_id' => 1])->exists());
    }

    /*
     * 2. Password reset
     */

    /**
     * Someone typing addresses into the reset page must not learn which ones have an account.
     *
     * Expects: the same message and no error for a known and an unknown address, and a reset
     * email only for the known one.
     */
    public function test_the_reset_page_answers_the_same_for_a_known_and_an_unknown_email(): void
    {
        Notification::fake();
        $member = $this->member();

        $known = $this->from('/password/reset')->post('/password/email', ['email' => $member->email]);
        $unknown = $this->from('/password/reset')->post('/password/email', ['email' => 'nobody@example.org']);

        $known->assertRedirect('/password/reset')->assertSessionHasNoErrors();
        $unknown->assertRedirect('/password/reset')->assertSessionHasNoErrors();
        $this->assertNotEmpty($known->getSession()->get('status'));
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        Notification::assertSentTo($member, ResetPassword::class);
        Notification::assertCount(1);
    }

    /*
     * 3. Email and name lookup used by the membership application
     */

    /**
     * The application only needs to know whether an email is taken and whether its owner may
     * re-apply, so that is all the lookup says. A current member's details stay private.
     *
     * Expects: in_use true and can_reapply false, with no id, name, photo or status.
     */
    public function test_looking_up_a_members_email_says_only_that_it_is_taken(): void
    {
        $member = $this->member();

        $this->actingAs($this->member())->post('/users/check_attributes', ['email' => $member->email])
            ->assertOk()->assertExactJson(['in_use' => true, 'can_reapply' => false]);
    }

    /**
     * A former member re-applying re-uses their old record, so the form needs that record's id.
     * The save checks the email again before it uses it.
     *
     * Expects: in_use and can_reapply true, and the record id; still no name, photo or status.
     */
    public function test_looking_up_a_former_members_email_offers_to_re_use_their_record(): void
    {
        $former = User::factory()->create(['status' => UserStatus::STATUS_INACTIVE]);

        $this->actingAs($this->member())->post('/users/check_attributes', ['email' => $former->email])
            ->assertOk()->assertExactJson(['in_use' => true, 'can_reapply' => true, 'user_id' => $former->id]);
    }

    /**
     * Expects: an email nobody uses is reported as free, and a person with no status history (some
     * older records) doesn't cause a server error.
     */
    public function test_looking_up_a_free_email_or_an_old_record_works(): void
    {
        $old = User::factory()->create(['status' => UserStatus::STATUS_INACTIVE]);
        UserStatus::query()->where('user_id', $old->id)->delete();

        $this->actingAs($this->member())->post('/users/check_attributes', ['email' => 'free@example.org'])
            ->assertOk()->assertExactJson(['in_use' => false]);
        $this->actingAs($this->member())->post('/users/check_attributes', ['email' => $old->email])
            ->assertOk()->assertExactJson(['in_use' => true, 'can_reapply' => true, 'user_id' => $old->id]);
    }

    /**
     * The name check only warns that someone with the same legal name exists.
     *
     * Expects: matches true or false, and nothing about the person.
     */
    public function test_looking_up_a_name_says_only_whether_it_matches(): void
    {
        $member = $this->member();

        $this->actingAs($this->member())->post('/users/check_attributes', ['first_name' => $member->first_name, 'last_name' => $member->last_name])
            ->assertOk()->assertExactJson(['matches' => true]);
        $this->actingAs($this->member())->post('/users/check_attributes', ['first_name' => 'No', 'last_name' => 'Such-Person'])
            ->assertOk()->assertExactJson(['matches' => false]);
    }

    /*
     * 4. Member directory and profiles
     */

    /**
     * Expects: a plain member's directory lists other members by name but not their email
     * address, not even in a hidden column.
     */
    public function test_a_member_does_not_see_email_addresses_in_the_directory(): void
    {
        $other = $this->member();

        $this->actingAs($this->member())->get('/members')->assertOk()
            ->assertSee($other->get_name())->assertDontSee($other->email);
    }

    /**
     * Expects: someone who manages members still sees (and can search by) email addresses.
     */
    public function test_a_user_manager_still_sees_email_addresses_in_the_directory(): void
    {
        $other = $this->member();

        $this->actingAs($this->member([['users', 'manage']]))->get('/members')->assertOk()->assertSee($other->email);
    }

    /**
     * Expects: a member can open the profile of an active member or a member on hiatus (the
     * people in the directory), without their email address.
     */
    public function test_a_member_can_open_a_current_members_profile_without_their_email(): void
    {
        foreach ([UserStatus::STATUS_ACTIVE, UserStatus::STATUS_HIATUS] as $status) {
            $other = $this->member(status: $status);

            $this->actingAs($this->member())->get("/members/{$other->id}/profile")->assertOk()
                ->assertSee($other->get_name())->assertDontSee($other->email);
        }
    }

    public static function provideNotInTheDirectory(): array
    {
        return [
            'applicant' => [UserStatus::STATUS_APPLICANT],
            'application denied' => [UserStatus::STATUS_APPLICANT_DENIED],
            'withdrawn' => [UserStatus::STATUS_INACTIVE],
            'removed' => [UserStatus::STATUS_TERMINATED],
            'suspended' => [UserStatus::STATUS_SUSPENDED],
        ];
    }

    /**
     * Profiles of people who are not in the directory are not for other members: applicants,
     * former members, and suspended members (suspension is for the Board only).
     *
     * Expects: 404, the same answer as a record that doesn't exist.
     */
    #[DataProvider('provideNotInTheDirectory')]
    public function test_a_member_cannot_open_the_profile_of_someone_not_in_the_directory(string $status): void
    {
        $other = $this->member(status: $status);

        $this->actingAs($this->member())->get("/members/{$other->id}/profile")->assertNotFound();
    }

    /**
     * Expects: a user manager can open anyone's profile, with the email, and a suspended member
     * can open their own.
     */
    public function test_a_user_manager_and_the_person_themselves_can_open_any_profile(): void
    {
        $applicant = $this->member(status: UserStatus::STATUS_APPLICANT);
        $suspended = $this->member(status: UserStatus::STATUS_SUSPENDED);

        $this->actingAs($this->member([['users', 'manage']]))->get("/members/{$applicant->id}/profile")->assertOk()->assertSee($applicant->email);
        $this->actingAs($suspended)->get("/members/{$suspended->id}/profile")->assertOk();
    }

    /*
     * 5. Status order
     */

    /**
     * A member is suspended and reinstated on the same day. Both changes have the same effective
     * date, so the one entered last must count.
     *
     * Expects: the member's current and last status are active, and the nightly job leaves them
     * active.
     */
    public function test_the_status_change_entered_last_counts_when_two_share_a_date(): void
    {
        $member = $this->member();
        $today = now()->startOfDay();
        UserStatus::query()->create(['user_id' => $member->id, 'status' => 'suspended', 'updated_by' => 0, 'created_at' => $today]);
        UserStatus::query()->create(['user_id' => $member->id, 'status' => 'active', 'updated_by' => 0, 'created_at' => $today]);

        $this->assertSame('active', $member->current_status()->first()->status);
        $this->assertSame('active', $member->last_status()->first()->status);

        $member->update(['status' => 'suspended']);
        $this->artisan('process:userstatus')->assertSuccessful();
        $this->assertSame('active', $member->fresh()->status);
    }

    /*
     * 6. Host name
     */

    /**
     * Only the site's own host name (from APP_URL) is accepted, so a link in an email can't be
     * pointed somewhere else. Laravel skips this check while tests run and on a local machine,
     * so the test checks that the check is installed and what it accepts.
     *
     * Expects: the trusted-host check runs on every request, and accepts kos.example.org but not
     * another host or a made-up subdomain.
     */
    public function test_only_the_sites_own_host_name_is_trusted(): void
    {
        config(['app.url' => 'https://kos.example.org']);

        $this->assertTrue(app(Kernel::class)->hasMiddleware(TrustHosts::class));
        $patterns = (new TrustHosts(app()))->hosts();
        $trusted = fn (string $host) => collect($patterns)->contains(fn ($p) => preg_match('{'.$p.'}i', $host) === 1);

        $this->assertTrue($trusted('kos.example.org'));
        $this->assertFalse($trusted('other.example.com'));
        $this->assertFalse($trusted('other.kos.example.org'));
    }

    /**
     * Devices or people may reach the server by another name or its address on the lab network.
     * Those names are listed in TRUSTED_HOSTS (config app.trusted_hosts).
     *
     * Expects: the listed names are accepted as well as the site's own, and nothing else.
     */
    public function test_extra_host_names_can_be_trusted(): void
    {
        config(['app.url' => 'https://kos.example.org', 'app.trusted_hosts' => ['10.0.0.5', 'kos.lab']]);

        $patterns = (new TrustHosts(app()))->hosts();
        $trusted = fn (string $host) => collect($patterns)->contains(fn ($p) => preg_match('{'.$p.'}i', $host) === 1);

        $this->assertTrue($trusted('kos.example.org'));
        $this->assertTrue($trusted('10.0.0.5'));
        $this->assertTrue($trusted('kos.lab'));
        $this->assertFalse($trusted('10.0.0.50'));
        $this->assertFalse($trusted('other.example.com'));
    }

    /*
     * 7. Training requests
     */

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

    /*
     * 8. Member numbers
     */

    /**
     * Member numbers are picked at random from 1000 to 9999 and must be unique. With every number
     * but one taken, the application must still go through and get the free one.
     *
     * Expects: no error, and the new applicant has the one free number.
     */
    public function test_a_new_applicant_gets_a_member_number_nobody_has(): void
    {
        $free = 4321;
        $taken = array_values(array_diff(range(1000, 9999), [$free]));
        $row = User::factory()->raw(['status' => 'inactive']);
        foreach (array_chunk($taken, 500) as $chunk) {
            DB::table('users')->insert(array_map(fn ($n) => ['email' => "taken{$n}@example.org", 'member_id' => $n] + $row, $chunk));
        }
        $this->submitApplication('new.applicant@example.org')->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($free, (int) User::query()->where('email', 'new.applicant@example.org')->value('member_id'));
    }

    /*
     * 9. Kiosk sign-in
     */

    /**
     * A member whose keys are disabled can't open the doors with their fob, so it mustn't sign
     * them in at the kiosk either.
     *
     * Expects: not signed in, and the kiosk shows Access Denied. An active member with a working
     * fob is still signed in.
     */
    public function test_a_fob_with_disabled_keys_does_not_sign_in_at_the_kiosk(): void
    {
        $disabled = $this->member();
        Key::query()->forceCreate(['user_id' => $disabled->id, 'rfid' => md5('fob-disabled'), 'description' => 'Fob']);
        UserFlag::query()->create(['user_id' => $disabled->id, 'flag' => UserFlag::FLAG_KEYS_DISABLED]);
        $working = $this->member();
        Key::query()->forceCreate(['user_id' => $working->id, 'rfid' => md5('fob-working'), 'description' => 'Fob']);

        $this->post('/kiosk/authenticate', ['rfid' => 'fob-disabled'])->assertOk()->assertSee('Access Denied');
        $this->assertGuest();

        $this->post('/kiosk/authenticate', ['rfid' => 'fob-working'])->assertRedirect('/kiosk');
        $this->assertAuthenticatedAs($working);
    }

    /**
     * Each try at the kiosk is a guess at a fob number, so only a limited number are allowed in a
     * minute. A queue of members signing in stays well under it.
     *
     * Expects: the first 20 tries in a minute are answered; the 21st is refused with 429.
     */
    public function test_the_kiosk_limits_tries_per_minute(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->post('/kiosk/authenticate', ['rfid' => "guess-{$i}"])->assertOk();
        }

        $this->post('/kiosk/authenticate', ['rfid' => 'guess-21'])->assertStatus(429);
    }

    /*
     * 10. Text members type in is shown as text
     */

    /**
     * Assigning a fob at the kiosk shows the member's name in large type. A name is whatever the
     * person typed, so it must be shown as text.
     *
     * Expects: the name appears escaped, never as markup.
     */
    public function test_a_name_on_the_kiosk_is_shown_as_text(): void
    {
        $named = $this->member();
        $named->update(['first_preferred' => '<b>Bold</b>']);

        $this->actingAs($this->member([['keys', 'manage']]))->post('/kiosk/create_key', ['rfid' => 'new-fob', 'user_id' => $named->id])
            ->assertOk()->assertSee('&lt;b&gt;Bold&lt;/b&gt;', false)->assertDontSee('<b>Bold</b>', false);
    }

    /**
     * The Facebook link on a profile is the address the member saved. Only a web address
     * (http or https) becomes a link; anything else, such as a javascript: address, is not shown.
     *
     * Expects: a javascript: address doesn't appear on the profile; an https address does.
     */
    public function test_a_facebook_link_on_a_profile_must_be_a_web_address(): void
    {
        $member = $this->member();
        UserSocial::query()->forceCreate(['user_id' => $member->id, 'service' => 'facebook', 'profile' => 'javascript:alert(1)']);
        $other = $this->member();
        UserSocial::query()->forceCreate(['user_id' => $other->id, 'service' => 'facebook', 'profile' => 'https://facebook.com/someone']);

        $this->actingAs($this->member())->get("/members/{$member->id}/profile")->assertOk()->assertDontSee('javascript:alert(1)', false);
        $this->actingAs($this->member())->get("/members/{$other->id}/profile")->assertOk()->assertSee('href="https://facebook.com/someone"', false);
    }

    /*
     * 11. Mailing lists
     */

    /**
     * A copy of kOS with no list addresses set (tests, staging, the demo server) sends no
     * application copies to the lists. The applicant's own confirmation still goes out.
     *
     * Expects: no list addresses by default, no application copies sent, the confirmation sent.
     */
    public function test_application_copies_go_nowhere_without_list_addresses(): void
    {
        $this->assertNull(config('kwartzlabos.membership_app.admin.to'));
        $this->assertNull(config('kwartzlabos.membership_app.members.to'));

        $this->submitApplication('quiet.applicant@example.org')->assertRedirect();

        Mail::assertNotQueued(MemberApp::class);
        Mail::assertSent(MemberAppInterviewConfirmation::class);
    }

    /**
     * Expects: with the addresses set, the Board copy and the members copy go to them.
     */
    public function test_application_copies_go_to_the_list_addresses_that_are_set(): void
    {
        config(['kwartzlabos.membership_app.admin.to' => 'board@example.org', 'kwartzlabos.membership_app.members.to' => 'members@example.org']);

        $this->submitApplication('loud.applicant@example.org')->assertRedirect();

        Mail::assertQueued(MemberApp::class, fn (MemberApp $mail) => $mail->build()->hasTo('board@example.org'));
        Mail::assertQueued(MemberApp::class, fn (MemberApp $mail) => $mail->build()->hasTo('members@example.org'));
    }

    /*
     * 12. Proxies
     */

    /**
     * In production kOS sends every plain-HTTP request to HTTPS. Behind a proxy that handles
     * HTTPS, the request reaches kOS as plain HTTP with an X-Forwarded-Proto: https header; unless
     * kOS believes that header, it redirects forever.
     *
     * Expects: TRUSTED_PROXIES is read into config trustedproxy.proxies (Laravel's setting). With
     * the proxy's address listed the page loads; the same header from any other address, or with
     * no proxies listed, is ignored and the request is sent to HTTPS.
     */
    public function test_the_https_header_is_believed_only_from_a_listed_proxy(): void
    {
        $this->assertSame(['trustedproxy.proxies' => null], ['trustedproxy.proxies' => config('trustedproxy.proxies', 'no setting')]);
        config(['app.env' => 'production']);
        // a full http:// address: the test client otherwise reuses the scheme of the last request
        $viaProxy = fn (string $from) => $this->withServerVariables(['REMOTE_ADDR' => $from])->withHeader('X-Forwarded-Proto', 'https')->get('http://localhost/login');

        $viaProxy('10.0.0.1')->assertRedirect();

        config(['trustedproxy.proxies' => '10.0.0.1']);
        $viaProxy('10.0.0.1')->assertOk();
        $viaProxy('10.0.0.99')->assertRedirect();
    }

    /*
     * 13. Team pages
     */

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
     * The team edit page lists only active members, so it can't show who else holds a role:
     * members on hiatus, suspended or former members. Saving it must leave their roles alone.
     *
     * Expects: after the lead saves the subject-expert list with one active member added, the
     * hiatus, suspended and former members are still subject experts; an active member left off
     * the list is removed, as before.
     */
    public function test_saving_a_team_keeps_the_roles_of_people_the_page_does_not_list(): void
    {
        $team = Team::create(['name' => 'Woodshop', 'description' => 'Wood tools']);
        $lead = $this->member();
        TeamAssignment::query()->create(['user_id' => $lead->id, 'team_id' => $team->id, 'team_role' => 'lead', 'gatekeeper_id' => 0, 'status' => 'active']);
        $unlisted = [];
        foreach ([UserStatus::STATUS_HIATUS, UserStatus::STATUS_SUSPENDED, UserStatus::STATUS_INACTIVE] as $status) {
            $unlisted[$status] = $this->member(status: $status);
        }
        $droppedActive = $this->member();
        foreach ([...array_values($unlisted), $droppedActive] as $person) {
            TeamAssignment::query()->create(['user_id' => $person->id, 'team_id' => $team->id, 'team_role' => 'sme', 'gatekeeper_id' => 0, 'status' => 'active']);
        }
        $added = $this->member();

        $this->actingAs($lead)->put("/teams/{$team->id}", ['name' => 'Woodshop', 'description' => 'Wood tools', 'sme' => [$added->id]])
            ->assertRedirect("/teams/{$team->id}/edit");

        $experts = TeamAssignment::query()->where(['team_id' => $team->id, 'team_role' => 'sme'])->pluck('user_id')->all();
        foreach ($unlisted as $status => $person) {
            $this->assertContains($person->id, $experts, "the {$status} member's role was removed");
        }
        $this->assertContains($added->id, $experts);
        $this->assertNotContains($droppedActive->id, $experts);
    }

    /*
     * 14. Forms
     */

    /**
     * Expects: a form with status disabled is a 404 to open and to submit, and nothing is saved.
     * Forms with status enabled (from the form builder) or active (the membership application)
     * still open.
     */
    public function test_a_disabled_form_cannot_be_opened_or_submitted(): void
    {
        $field = ['cdf75849-ccb8-4cdf' => ['type' => 'input', 'label' => 'Your answer', 'name' => null, 'length' => null, 'mask' => null, 'required' => 0]];
        $form = fn (string $status) => Form::query()->create(['name' => "A {$status} form", 'description' => '', 'status' => $status, 'fields' => json_encode($field)]);
        $disabled = $form('disabled');

        $this->actingAs($this->member())->get("/forms/{$disabled->id}")->assertNotFound();
        $this->actingAs($this->member())->post("/forms/{$disabled->id}/save", ['form_id' => $disabled->id, 'element-cdf75849-ccb8-4cdf' => 'hello'])->assertNotFound();
        $this->assertSame(0, FormSubmission::query()->count());

        $this->actingAs($this->member())->get("/forms/{$form('enabled')->id}")->assertOk();
        $this->actingAs($this->member())->get("/forms/{$form('active')->id}")->assertOk();
    }

    /**
     * Forms can't be edited in kOS (there is no edit page), so the list doesn't offer it, and an
     * active form is shown as enabled.
     *
     * Expects: no Edit link on /forms, and the membership application listed as Enabled.
     */
    public function test_the_forms_list_shows_no_edit_link_and_active_forms_as_enabled(): void
    {
        $this->seed(FormsTableSeeder::class);

        $this->actingAs($this->superuser())->get('/forms')->assertOk()
            ->assertDontSee('/form/1/edit', false)->assertSee('Enabled')->assertDontSee('Disabled');
    }

    /**
     * Submits the membership application (form 1, from the forms seeder) as a signed-in member,
     * with mail faked and the Slack announcement stubbed out.
     */
    private function submitApplication(string $email)
    {
        $this->seed(FormsTableSeeder::class);
        Mail::fake();
        $this->mock(KosBot::class)->shouldReceive('postNewAppplicantMessage')->once();

        return $this->actingAs($this->member())->post('/forms/1/save', [
            'form_id' => 1, 'element-cdf75849-ccb8-4cdf' => 'i',
            'first_name' => 'New', 'last_name' => 'Applicant', 'email' => $email,
            'phone' => '(123) 456-7890', 'address' => '1 Any Street', 'city' => 'Kitchener',
            'province' => 'ON', 'postal' => 'A1A 1A1', 'photo' => 'photo-file',
        ]);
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

    private function superuser(): User
    {
        $user = $this->member();
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => 1]);

        return $user;
    }

    private function tool(): Gatekeeper
    {
        return Gatekeeper::factory()->create(['team_id' => Team::create(['name' => 'Woodshop', 'description' => 'Wood tools'])->id]);
    }
}
