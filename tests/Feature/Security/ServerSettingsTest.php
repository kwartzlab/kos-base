<?php

namespace Tests\Feature\Security;

use App\Mail\MemberApp;
use App\Mail\MemberAppInterviewConfirmation;
use App\Mail\SlackInvite;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use App\Services\Slack\KosBot;
use Database\Seeders\FormsTableSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Settings that belong to one server, in its .env.
 *
 *  1. Host name. kOS answers only to its own host names, so links in emails always point to it.
 *     Someone who opens a page by another name is sent to the right one.
 *  2. Mailing lists. The Board and members list addresses come from the server's settings, so a
 *     test or staging copy without them never mails the real lists.
 *  3. Proxies. Behind a proxy that handles HTTPS, kOS believes the proxy's "this was HTTPS" header
 *     only from the proxy addresses listed in TRUSTED_PROXIES.
 */
final class ServerSettingsTest extends TestCase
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

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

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

    /**
     * Someone opens kOS from an old bookmark that uses another name for the server.
     *
     * Why: an error page would not tell them where kOS is.
     *
     * Expects: sent to the same page at APP_URL. The redirect is temporary, because browsers
     * remember a permanent one even after a wrong APP_URL is corrected.
     */
    #[TestWith(['/login'])]
    #[TestWith(['/reports/member-status-report?status=active&page=2'])]
    public function test_opening_a_page_by_another_name_goes_to_the_right_address(string $page): void
    {
        $this->trustOnly('https://kos.example.org');

        $this->get('http://old-name.example.com'.$page)
            ->assertStatus(302)
            ->assertHeader('Location', 'https://kos.example.org'.$page);
    }

    /**
     * A door, a tool, another program or a submitted form uses a name that is not listed.
     *
     * Why: a redirect drops what was sent, such as a door's swipes. After an error, the door
     * keeps them and tries again.
     *
     * Expects: refused with a 400, never redirected.
     */
    #[TestWith(['POST', '/keys'])]
    #[TestWith(['GET', '/keys'])]
    #[TestWith(['GET', '/api/user_statuses'])]
    #[TestWith(['POST', '/password/email'])]
    #[TestWith(['POST', '/deploy'])]
    public function test_devices_programs_and_forms_are_refused_by_another_name(string $method, string $path): void
    {
        $this->trustOnly('https://kos.example.org');

        $this->call($method, 'http://old-name.example.com'.$path)->assertStatus(400);
    }

    /**
     * APP_URL was left without "https://", so kOS can't tell its own address from it.
     *
     * Expects: a 400, not a redirect to a broken address.
     */
    public function test_nobody_is_redirected_when_app_url_is_not_a_full_address(): void
    {
        config(['app.trusted_hosts' => ['10.0.0.5']]);
        $this->trustOnly('kos.example.org');

        $this->get('http://old-name.example.com/login')->assertStatus(400);
    }

    /**
     * Someone uses kOS by a name that is listed in TRUSTED_HOSTS, such as an address that only
     * works at the lab, and that causes an email.
     *
     * Why: the person who gets the email may not be able to open that address.
     *
     * Expects: the photo in a membership application and the link in a Slack invitation both
     * use APP_URL.
     */
    public function test_links_in_emails_use_app_url(): void
    {
        config(['app.url' => 'https://kos.example.org', 'kwartzlabos.membership_app.admin.to' => 'board@example.org']);

        $this->submitApplication('lab.applicant@example.org', 'http://10.0.0.5')->assertRedirect();

        Mail::assertQueued(MemberApp::class, fn (MemberApp $mail) => $mail->photo === 'https://kos.example.org/storage/images/users/photo-file.jpeg');
        $this->assertStringStartsWith('https://kos.example.org/slack', (new SlackInvite($this->member()))->inviteUrl);
    }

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

    /** Turns on the host check, which Laravel skips while tests run, for a server with this APP_URL. */
    private function trustOnly(string $app_url): void
    {
        config(['app.url' => $app_url]);
        Request::setTrustedHosts((new TrustHosts(app()))->hosts());
    }

    /**
     * Submits the membership application (form 1, from the forms seeder) as a signed-in member,
     * with mail faked and the Slack announcement stubbed out.
     */
    private function submitApplication(string $email, string $site = '')
    {
        $this->seed(FormsTableSeeder::class);
        Mail::fake();
        $this->mock(KosBot::class)->shouldReceive('postNewAppplicantMessage')->once();

        return $this->actingAs($this->member())->post($site.'/forms/1/save', [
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
}
