<?php

namespace Tests\Feature\Security;

use App\Models\Role;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Tests\TestCase;

/**
 * Settings that belong to one server, in its .env.
 *
 *  1. Host name. kOS answers only to its own host names, so links in emails always point to it.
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
}
