<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\FormsController;
use App\Http\Controllers\GatekeepersController;
use App\Models\Key;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/**
 * What this file guards: an email address, a password and a fob each let someone act as a member.
 *
 *  1. Nobody changes the email address, password or fobs of a person who has a permission that
 *     they don't have themselves. The superuser role counts as having every permission.
 *  2. A new email address must look like one and a new password must be long enough, wherever it
 *     is set.
 *  3. Signing in leads to a page in kOS, never to another site.
 *  4. Generated passwords and gatekeeper keys can't be predicted.
 *
 * All people here are made up.
 */
final class AccountChangesTest extends TestCase
{
    use RefreshDatabase;

    private const DENIED = 'This person has permissions that you do not have';

    protected function setUp(): void
    {
        parent::setUp();

        // role 1 is the superuser role, so create it first and no other role gets that id
        $role = new Role(['name' => 'Superuser', 'description' => '']);
        $role->id = 1;
        $role->save();
    }

    /**
     * @return array<string, array{0: array<int, array{0: string, 1: string}>|null, 1: array<string, string>}>
     */
    public static function provideChangesToSomeoneWithMorePermissions(): array
    {
        $password = ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'];

        return [
            'email of a superuser' => [null, ['email' => 'new@example.org']],
            'password of a superuser' => [null, $password],
            'email of someone who manages roles' => [[['roles', 'manage']], ['email' => 'new@example.org']],
            'password of someone who manages roles' => [[['roles', 'manage']], $password],
        ];
    }

    /**
     * Someone who manages users opens the page of a person with a permission they don't have, and
     * changes the email address or the password. With either, they could sign in as that person and
     * use permissions nobody gave them.
     *
     * Expects: the page says why it refused, and nothing is saved, not even the other fields.
     *
     * @param  array<int, array{0: string, 1: string}>|null  $permissions  null for a superuser
     * @param  array<string, string>  $change
     */
    #[DataProvider('provideChangesToSomeoneWithMorePermissions')]
    public function test_a_user_manager_cannot_change_the_sign_in_of_someone_with_more_permissions(?array $permissions, array $change): void
    {
        $target = $permissions === null ? $this->superuser() : $this->member($permissions);
        $before = $target->fresh()->getAttributes();

        $this->actingAs($this->member([['users', 'manage']]))
            ->put("/users/{$target->id}", $change + ['city' => 'Elsewhere'] + $this->details($target))
            ->assertSessionHasErrors(array_key_first($change));

        $this->assertStringContainsString(self::DENIED, session('errors')->first());
        $this->assertSame($before, $target->fresh()->getAttributes());
    }

    /**
     * The same person corrects an address or a phone number on that page. That gives nobody any
     * power, and it is everyday work for the people who look after the member list.
     *
     * Expects: the city is saved, and the email address and password stay as they were.
     */
    public function test_a_user_manager_can_still_change_the_other_details_of_someone_with_more_permissions(): void
    {
        $target = $this->superuser();

        $this->actingAs($this->member([['users', 'manage']]))
            ->put("/users/{$target->id}", ['city' => 'Elsewhere'] + $this->details($target))
            ->assertSessionHasNoErrors();

        $this->assertSame('Elsewhere', $target->fresh()->city);
        $this->assertSame($target->password, $target->fresh()->password);
    }

    /**
     * Most changes are for ordinary members, or between people with the same permissions.
     *
     * Expects: a user manager changes the email address and password of a member with no role and
     * of another user manager; a superuser changes those of another superuser.
     */
    public function test_the_sign_in_of_someone_without_extra_permissions_can_be_changed(): void
    {
        $manager = $this->member([['users', 'manage'], ['keys', 'manage']]);

        foreach ([[$manager, $this->member()], [$manager, $this->member([['users', 'manage']])], [$this->superuser(), $this->superuser()]] as $i => [$by, $target]) {
            $this->actingAs($by)->put("/users/{$target->id}", [
                'email' => "changed-$i@example.org", 'password' => 'a-new-password', 'password_confirmation' => 'a-new-password',
            ] + $this->details($target))->assertSessionHasNoErrors();

            $this->assertSame("changed-$i@example.org", $target->fresh()->email);
            $this->assertTrue(Hash::check('a-new-password', $target->fresh()->password));
        }
    }

    /**
     * A fob signs its owner in at the kiosk. So assigning a fob to someone is a way to act as them,
     * and moving their fob to someone else takes it away from them.
     *
     * Expects: both are refused with a page that says why, and no fob is added, moved or removed.
     */
    public function test_a_fob_cannot_be_assigned_to_or_taken_from_someone_with_more_permissions(): void
    {
        $superuser = $this->superuser();
        $member = $this->member();
        $theirs = Key::query()->create(['user_id' => $superuser->id, 'rfid' => md5('their-fob'), 'description' => '']);
        $this->actingAs($this->member([['keys', 'manage']]));

        $this->post('/kiosk/store_key', ['yes' => '1', 'rfid' => 'new-fob', 'user_id' => $superuser->id])->assertOk()->assertSee(self::DENIED);
        $this->post('/kiosk/store_key', ['yes' => '1', 'rfid' => 'their-fob', 'user_id' => $member->id])->assertOk()->assertSee(self::DENIED);

        $this->assertSame([$theirs->id => $superuser->id], Key::query()->pluck('user_id', 'id')->all());
    }

    /**
     * The everyday case at the kiosk: a new fob for a member, then the same fob for another member.
     *
     * Expects: the fob belongs to the first member, then only to the second.
     */
    public function test_a_fob_can_still_be_assigned_and_moved_between_members(): void
    {
        [$first, $second] = [$this->member(), $this->member()];
        $this->actingAs($this->member([['keys', 'manage']]));

        foreach ([$first, $second] as $owner) {
            $this->post('/kiosk/store_key', ['yes' => '1', 'rfid' => 'a-fob', 'user_id' => $owner->id])->assertOk()->assertSee('Key Added Successfully');
            $this->assertSame([$owner->id], Key::query()->where('rfid', md5('a-fob'))->pluck('user_id')->all());
        }
    }

    /**
     * The member page lists a person's fobs with a Delete button, which follows the same rule.
     *
     * Expects: no Delete button and a refusal for someone with more permissions, and the fob is
     * still there; the button shows for an ordinary member.
     */
    public function test_a_fob_of_someone_with_more_permissions_cannot_be_deleted(): void
    {
        $superuser = $this->superuser();
        $member = $this->member();
        $key = Key::query()->create(['user_id' => $superuser->id, 'rfid' => md5('their-fob'), 'description' => '']);
        $other = Key::query()->create(['user_id' => $member->id, 'rfid' => md5('other-fob'), 'description' => '']);
        $this->actingAs($this->member([['users', 'manage'], ['keys', 'manage']]));

        $this->get("/users/{$superuser->id}/edit")->assertOk()->assertDontSee("destroy_key/{$key->id}")->assertSee(self::DENIED);
        $this->post("/users/{$superuser->id}/destroy_key/{$key->id}")->assertForbidden();
        $this->get("/users/{$member->id}/edit")->assertOk()->assertSee("destroy_key/{$other->id}")->assertDontSee(self::DENIED);

        $this->assertNotNull($key->fresh());
    }

    /**
     * A lost fob must be stopped quickly, by whoever is there. Disabling fobs gives nobody any power,
     * but turning them on again makes the lost one work.
     *
     * Expects: a user manager can disable the fobs of a superuser, and is refused when they try to
     * turn them on again; a superuser can do that.
     */
    public function test_anyone_who_manages_users_can_disable_fobs_but_not_always_turn_them_on_again(): void
    {
        $superuser = $this->superuser();
        $switch = "/users/{$superuser->id}/toggle_flag/keys_disabled";
        $disabled = fn () => $superuser->flags()->where('flag', 'keys_disabled')->exists();
        $manager = $this->member([['users', 'manage']]);

        $this->actingAs($manager)->post($switch)->assertOk();
        $this->assertTrue($disabled());

        $this->actingAs($manager)->post($switch)->assertForbidden();
        $this->assertTrue($disabled());

        $this->actingAs($this->superuser())->post($switch)->assertOk();
        $this->assertFalse($disabled());
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
     */
    public static function provideBadSignInDetails(): array
    {
        $cases = [];
        foreach (['users', 'members'] as $page) {
            $cases["short password on /$page"] = [$page, ['password' => 'short-7', 'password_confirmation' => 'short-7'], 'password'];
            $cases["not an email address on /$page"] = [$page, ['email' => 'not an email'], 'email'];
            $cases["an email address in use on /$page"] = [$page, ['email' => 'taken@example.org'], 'email'];
        }

        return $cases;
    }

    /**
     * A password or email address can be changed on the admin page and on a member's own profile.
     * The password reset page already asks for 8 characters. A short one could be guessed, and a
     * wrong address means the member can't reset their password.
     *
     * Expects: each page refuses it with an error for that field, and nothing is saved.
     *
     * @param  array<string, string>  $change
     */
    #[DataProvider('provideBadSignInDetails')]
    public function test_a_short_password_or_a_bad_email_address_is_refused(string $page, array $change, string $field): void
    {
        $this->member()->update(['email' => 'taken@example.org']);
        $person = $this->member([['users', 'manage']]);
        $before = $person->fresh()->getAttributes();

        $this->actingAs($person)->put("/$page/{$person->id}", $change + $this->details($person))->assertSessionHasErrors($field);

        $this->assertSame($before, $person->fresh()->getAttributes());
    }

    /**
     * After signing in, a member goes back to the page they came from. The browser says which page
     * that was, and it can name any site, including one made to look like kOS.
     *
     * Expects: a page in kOS is followed; every other address leads to the dashboard.
     */
    public function test_signing_in_returns_only_to_a_page_in_kos(): void
    {
        $member = $this->member();
        $member->update(['password' => Hash::make('a-password')]);
        $kos = url('/');

        $addresses = [
            "$kos/members" => "$kos/members",
            'https://example.net/login' => '/dashboard',
            "$kos.example.net/login" => '/dashboard',
            "$kos@example.net/login" => '/dashboard',
        ];

        foreach ($addresses as $from => $to) {
            $this->flushSession();
            $this->get('/login', ['referer' => $from])->assertOk();
            $this->post('/login', ['email' => $member->email, 'password' => 'a-password'])->assertRedirect($to);
            auth()->logout();
        }
    }

    /**
     * A new applicant gets a generated password, and each door and tool gets a generated key. PHP's
     * ordinary random numbers repeat when they start from the same seed, so they can be worked out.
     *
     * Expects: starting from the same seed twice gives different values, each 32 characters long.
     */
    public function test_generated_passwords_and_gatekeeper_keys_cannot_be_predicted(): void
    {
        $generators = [
            fn () => app(GatekeepersController::class)->generate_auth_key(),
            fn () => (new ReflectionMethod(FormsController::class, 'generate_random_password'))->invoke(app(FormsController::class)),
        ];

        foreach ($generators as $generate) {
            mt_srand(1);
            $first = $generate();
            mt_srand(1);
            $second = $generate();

            $this->assertNotSame($first, $second);
            $this->assertSame(32, strlen($first));
        }
    }

    /**
     * The fields the admin page and the profile page always send, as they are now.
     *
     * @return array<string, string>
     */
    private function details(User $user): array
    {
        return [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'first_preferred' => 'Alex',
            'last_preferred' => 'Madeup',
            'email' => $user->email,
            'address' => '1 Made Up Street',
            'city' => 'Kitchener',
            'province' => 'ON',
            'postal' => 'N2G 1A1',
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $permissions  [object, operation] pairs granted through one role.
     */
    private function member(array $permissions = []): User
    {
        $user = User::factory()->create(['status' => UserStatus::STATUS_ACTIVE]);
        UserStatus::query()->create(['user_id' => $user->id, 'status' => 'active', 'updated_by' => 0, 'created_at' => now()->subYear()]);

        if ($permissions) {
            $role = Role::query()->create(['name' => 'role-'.$user->id, 'description' => '']);
            foreach ($permissions as [$object, $operation]) {
                RolePermission::query()->create(['role_id' => $role->id, 'object' => $object, 'operation' => $operation]);
            }
            UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);
        }

        return $user->fresh();
    }

    private function superuser(): User
    {
        $user = $this->member();
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => 1]);

        return $user;
    }
}
