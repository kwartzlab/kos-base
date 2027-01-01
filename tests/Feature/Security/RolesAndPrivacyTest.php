<?php

namespace Tests\Feature\Security;

use App\Models\Key;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserFlag;
use App\Models\UserRole;
use App\Models\UserSocial;
use App\Models\UserStatus;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Who can change roles, and what members can find out about each other.
 *
 *  1. Roles. Only a superuser opens or changes the Superuser role. Nobody else adds themselves to
 *     a role or changes a role they hold.
 *  2. Password reset. The reset page gives the same answer whether or not an email address has an
 *     account.
 *  3. Member directory and profiles. Members see each other's names, photos and teams, not email
 *     addresses, and only for the people in the directory.
 *  4. Kiosk sign-in. A fob signs in at the kiosk only for an active member whose keys aren't
 *     disabled, and the kiosk limits how many fobs can be tried in a minute.
 *  5. Text members type in is shown as text. A name on the kiosk and a Facebook link on a profile
 *     can't carry a script.
 */
final class RolesAndPrivacyTest extends TestCase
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
        $this->actingAs($manager)->post("/roles/1/remove_user/{$superuser->id}")->assertForbidden();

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

    /**
     * The mail server is down when someone asks for a reset link.
     *
     * Why: only a known address gets an email, so an error page would show who has an account.
     *
     * Expects: the usual answer.
     */
    public function test_the_reset_page_answers_the_same_when_the_email_cannot_be_sent(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $known = $this->from('/password/reset')->post('/password/email', ['email' => $this->member()->email])->assertRedirect('/password/reset');
        $answer = $known->getSession()->get('status');
        $unknown = $this->from('/password/reset')->post('/password/email', ['email' => 'nobody@example.org'])->assertRedirect('/password/reset');

        $this->assertNotNull($answer);
        $this->assertSame($answer, $unknown->getSession()->get('status'));
    }

    /**
     * The page that sets the new password also asks for an email address. Someone without a valid
     * link tries it with a member's address, then with one nobody has.
     *
     * Expects: the same error for both, as a page and as JSON, and the member's password unchanged.
     */
    public function test_setting_a_new_password_without_a_valid_link_answers_the_same_for_every_email(): void
    {
        $member = $this->member();
        $password = $member->password;
        $try = ['token' => 'made-up', 'password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'];
        $answers = [];

        foreach (['known' => $member->email, 'unknown' => 'nobody@example.org'] as $who => $email) {
            $page = $this->from('/password/reset/made-up')->post('/password/reset', $try + ['email' => $email])->assertSessionHasErrors('email');
            $answers[$who] = [
                $page->getSession()->get('errors')->first('email'),
                $this->postJson('/password/reset', $try + ['email' => $email])->assertUnprocessable()->json(),
            ];
        }

        $this->assertSame($answers['known'], $answers['unknown']);
        $this->assertSame($password, $member->fresh()->password);
    }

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
     * The home page shows everyone the latest applicants, who are not in the directory.
     *
     * Why: a link that ends in "not found" looks like kOS is broken.
     *
     * Expects: a member sees the applicant's name without a link; a user manager gets the link.
     */
    public function test_a_name_links_to_a_profile_only_for_someone_who_can_open_it(): void
    {
        $applicant = $this->member([], UserStatus::STATUS_APPLICANT);
        $link = "href=\"/members/{$applicant->id}/profile\"";

        $this->actingAs($this->member())->get('/')->assertOk()->assertSee($applicant->get_name())->assertDontSee($link, false);
        $this->actingAs($this->member([['users', 'manage']]))->get('/')->assertOk()->assertSee($link, false);
    }

    /**
     * Expects: a user manager can open anyone's profile, with the email, and a member on hiatus
     * can open their own.
     */
    public function test_a_user_manager_and_the_person_themselves_can_open_any_profile(): void
    {
        $applicant = $this->member(status: UserStatus::STATUS_APPLICANT);
        $onHiatus = $this->member(status: UserStatus::STATUS_HIATUS);

        $this->actingAs($this->member([['users', 'manage']]))->get("/members/{$applicant->id}/profile")->assertOk()->assertSee($applicant->email);
        $this->actingAs($onHiatus)->get("/members/{$onHiatus->id}/profile")->assertOk();
    }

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

        // the kiosk has no keyboard, so its page has to go back to the start by itself
        $this->post('/kiosk/authenticate', ['rfid' => 'guess-21'])->assertStatus(429)->assertSee('http-equiv="refresh"', false)->assertSee('url=/kiosk');
    }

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
}
