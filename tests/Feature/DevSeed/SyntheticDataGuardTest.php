<?php

namespace Tests\Feature\DevSeed;

use App\DevSeed\DbWriter;
use App\DevSeed\SyntheticDataGuard;
use App\DevSeed\SyntheticDataRefused;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The guard in front of the synthetic data tools (the generator and the rollback), added with
 * those tools in December 2026. The tools delete and rewrite members, statuses, keys and swipes,
 * so they must never run against production. The guard has several independent checks, and each
 * one must refuse on its own: every test below breaks exactly one check on an otherwise safe
 * setup and expects a refusal.
 *
 * Why: if one check is ever weakened or misconfigured (a wrong APP_ENV, a copied .env), the others
 * must still stop the tools. Nightly backups are the last line, not these tests.
 */
final class SyntheticDataGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A safe setup: allowed environment, opted in, no production names, a marked database.
        config([
            'synthetic.enabled' => true,
            'app.url' => 'http://localhost',
            'synthetic.production_server_hostnames' => [],
            'synthetic.production_databases' => [],
        ]);
        User::factory()->create(['id' => 1, 'email' => 'hannah.brooks@example.com']);
        $this->markAsBaseSeed();
    }

    /**
     * With every check passing, the guard allows the tools.
     *
     * Why: the refusals below only mean something if this same setup is otherwise allowed.
     */
    public function test_a_marked_development_database_is_allowed(): void
    {
        $this->assertSame([], SyntheticDataGuard::problems());
        SyntheticDataGuard::assertSafe();
        $this->assertTrue(SyntheticDataGuard::environmentAllows());
    }

    // ---- Only allowlisted environments -----------------------------------------------------

    /**
     * Any APP_ENV outside the allowlist is refused, including production and near-misses.
     *
     * Why: an allowlist means a typo or a new environment name refuses instead of slipping through.
     */
    #[DataProvider('otherEnvironments')]
    public function test_an_environment_outside_the_allowlist_is_refused(string $env): void
    {
        $this->app['env'] = $env;

        $this->assertRefused('The environment is "'.$env.'"');
        $this->assertFalse(SyntheticDataGuard::environmentAllows());
    }

    // Production, a staging name, and two typos of allowed names.
    public static function otherEnvironments(): array
    {
        return [['production'], ['staging'], ['locall'], ['Local']];
    }

    // ---- Explicit opt-in -------------------------------------------------------------------

    /**
     * Without SYNTHETIC_DATA_TOOLS=true in .env the tools are refused, even in a local environment.
     *
     * Why: a server has to opt in on purpose; production's .env never will.
     */
    public function test_the_tools_are_refused_without_the_opt_in(): void
    {
        config(['synthetic.enabled' => false]);

        $this->assertRefused('SYNTHETIC_DATA_TOOLS=true is not set');
    }

    // ---- Production names ------------------------------------------------------------------

    /**
     * APP_URL pointing at the production address is refused.
     *
     * Why: a production .env copied to another machine still carries production's APP_URL.
     */
    public function test_the_production_address_in_app_url_is_refused(): void
    {
        config(['app.url' => 'https://kos.kwartzlab.ca']);

        $this->assertRefused('The host in APP_URL is kos.kwartzlab.ca');
    }

    /**
     * A request that arrives at the production address is refused.
     *
     * Why: whatever the configuration says, a page served as kos.kwartzlab.ca is production.
     */
    public function test_a_request_to_the_production_address_is_refused(): void
    {
        $this->app->instance('request', Request::create('https://KOS.kwartzlab.ca/dev/generate'));

        $this->assertRefused('The host in the request is kos.kwartzlab.ca');
    }

    /**
     * A server whose hostname is listed as production is refused.
     *
     * Why: the server owners can name the production machines, independent of any app setting.
     */
    public function test_a_production_server_hostname_is_refused(): void
    {
        config(['synthetic.production_server_hostnames' => [strtoupper(gethostname())]]);

        $this->assertRefused('a production server');
    }

    /**
     * A database listed as production is refused, by name or by host and name.
     *
     * Why: a development copy of the app pointed at the production database must still refuse.
     */
    public function test_a_production_database_is_refused(): void
    {
        $c = config('database.default');
        $name = config("database.connections.$c.database");

        config(['synthetic.production_databases' => [$name]]);
        $this->assertRefused('a production database');

        config(['synthetic.production_databases' => [config("database.connections.$c.host").'/'.$name]]);
        $this->assertRefused('a production database');
    }

    // ---- The database must be synthetic ----------------------------------------------------

    /**
     * A database without the base seed's tagged audit entries is refused.
     *
     * Why: production has no base seed, so a missing mark means this is not a synthetic database.
     */
    public function test_a_database_without_the_base_seed_mark_is_refused(): void
    {
        DB::table('audits')->delete();

        $this->assertRefused('does not carry the base seed\'s mark');
    }

    /**
     * A database whose member 1 has a real email address is refused, even with the tag present.
     *
     * Why: member 1 is a made-up founder in every synthetic database; in production it is a person.
     */
    public function test_a_database_whose_first_member_is_real_is_refused(): void
    {
        DB::table('users')->where('id', 1)->update(['email' => 'someone@gmail.com']);

        $this->assertRefused('does not carry the base seed\'s mark');
    }

    /**
     * Up to 25 real-looking accounts are allowed; a 26th is refused.
     *
     * Why: a developer may add a few accounts by hand, but many real addresses mean real people.
     */
    public function test_too_many_real_looking_accounts_are_refused(): void
    {
        foreach (range(1, 25) as $i) {
            User::factory()->create(['email' => "person$i@gmail.com"]);
        }
        $this->assertSame([], SyntheticDataGuard::problems());

        User::factory()->create(['email' => 'person26@gmail.com']);
        $this->assertRefused('26 members with real-looking email addresses');
    }

    // ---- Every entry point asks ------------------------------------------------------------

    /**
     * The database writer refuses before its first write, whoever started the run.
     *
     * Why: this is the last check in code; a new page or command added later is still covered.
     */
    public function test_the_database_writer_refuses_before_writing(): void
    {
        config(['synthetic.enabled' => false]);

        $this->expectException(SyntheticDataRefused::class);
        new DbWriter('/nonexistent.png');
    }

    /**
     * The generate command refuses with the guard's reasons and writes nothing.
     *
     * Why: the command line is an entry point of its own.
     */
    public function test_the_generate_command_refuses_with_the_reasons(): void
    {
        $this->app['env'] = 'production';
        $users = DB::table('users')->count();

        $this->artisan('devseed:generate', ['--days' => 1])
            ->expectsOutputToContain('refused')
            ->expectsOutputToContain('The environment is "production"')
            ->assertFailed();
        $this->assertSame($users, DB::table('users')->count());
    }

    // The base seed's mark: one audit entry tagged as the base seed's.
    private function markAsBaseSeed(): void
    {
        DB::table('audits')->insert(['event' => 'created', 'auditable_type' => 'App\\Models\\User', 'auditable_id' => 1,
            'tags' => SyntheticDataGuard::BASE_TAG, 'created_at' => now(), 'updated_at' => now()]);
    }

    // The guard refuses, and one of its reasons contains $reason.
    private function assertRefused(string $reason): void
    {
        $problems = SyntheticDataGuard::problems();
        $this->assertNotSame([], $problems);
        $this->assertStringContainsString($reason, implode("\n", $problems));
        try {
            SyntheticDataGuard::assertSafe();
            $this->fail('assertSafe() did not refuse.');
        } catch (SyntheticDataRefused $e) {
            $this->assertSame($problems, $e->reasons);
        }
    }
}
