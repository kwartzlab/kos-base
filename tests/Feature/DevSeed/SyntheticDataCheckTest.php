<?php

namespace Tests\Feature\DevSeed;

use App\DevSeed\DbWriter;
use App\DevSeed\SyntheticDataGuard;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Models\UserRole;
use App\Models\UserStatus;
use App\Support\SyntheticDataCheck;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The synthetic data check (App\Support\SyntheticDataCheck): the synthetic:check command, which
 * deploy.sh runs after every deploy, and the Synthetic data card on /devinfo with its Check now
 * button. It looks for the marks the data synthesizer and the old development seed leave behind.
 *
 * Why: made-up development data must never reach production, and nothing else would notice if it
 * did. Unlike the synthesizer the check must work in production, and it shows counts only so it
 * never puts members' details on a page.
 */
final class SyntheticDataCheckTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();

        // Its own storage folder, so a developer's real marker file or last result never counts.
        $this->storage = sys_get_temp_dir().'/synthetic-check-'.uniqid();
        $this->app->instance(SyntheticDataCheck::class, new SyntheticDataCheck($this->storage));

        // Role id 1 is the superuser role; claim it so other roles never get it.
        $role = new Role(['name' => 'Superuser', 'description' => '']);
        $role->id = 1;
        $role->save();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    /**
     * A database of real-looking members passes.
     *
     * Expects: "none found", exit code 0, and the result kept for /devinfo.
     */
    public function test_a_clean_database_passes(): void
    {
        $this->realMember();

        $this->artisan('synthetic:check')
            ->expectsOutputToContain('none found')
            ->assertExitCode(0);

        $last = app(SyntheticDataCheck::class)->last();
        $this->assertNotNull($last);
        $this->assertSame([], SyntheticDataCheck::found($last));
    }

    /**
     * Each mark is found on its own.
     *
     * Expects: exit code 1, a warning, and the mark's line with its count.
     */
    #[DataProvider('marks')]
    public function test_each_mark_is_found(Closure $plant, string $label): void
    {
        $this->realMember();
        $plant($this);

        $this->artisan('synthetic:check')
            ->expectsOutputToContain('WARNING')
            ->expectsOutputToContain($label)
            ->assertExitCode(1);
    }

    public static function marks(): array
    {
        return [
            'base seed audit tag' => [fn (self $t) => $t->audit(SyntheticDataGuard::BASE_TAG), 'Audit entries made by the synthesizer'],
            'generator audit tag' => [fn (self $t) => $t->audit(DbWriter::TAG), 'Audit entries made by the synthesizer'],
            'generated swipe' => [fn () => DB::table('authentications')->insert(['gatekeeper_id' => 1, 'rfid' => '1', 'result' => 'granted', 'meta_data' => DbWriter::SWIPE_META]), 'Door and tool swipes made by the synthesizer'],
            '@example.com account' => [fn (self $t) => $t->realMember(['email' => 'pat.lee@example.com']), 'Accounts with an @example.com email address'],
            'development password' => [fn (self $t) => $t->realMember(['password' => DbWriter::PASSWORD_HASHES[1]]), 'Accounts with the synthesizer\'s development password'],
            'old development seed account' => [fn (self $t) => $t->realMember(['email' => 'bod-dev@kwartzlab.ca']), 'Accounts from the old development seed (db:seed)'],
            'marker file' => [fn (self $t) => $t->markerFile(), 'The synthesizer\'s marker file'],
        ];
    }

    /**
     * The check prints counts only, never a member's name or email address.
     *
     * Why: the result is shown on /devinfo and in the deploy log, and production data must not
     * leak through either.
     */
    public function test_it_shows_counts_only(): void
    {
        $this->realMember(['first_name' => 'Quentin', 'last_name' => 'Zebedee', 'email' => 'quentin.zebedee@example.com']);

        $this->artisan('synthetic:check')
            ->expectsOutputToContain('Accounts with an @example.com email address: 1')
            ->doesntExpectOutputToContain('Quentin')
            ->doesntExpectOutputToContain('zebedee')
            ->assertExitCode(1);
    }

    /**
     * The check runs in production, where the synthesizer itself is switched off.
     *
     * Why: production is the one place it matters; it must not sit behind the synthesizer's guard.
     */
    public function test_it_runs_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.env' => 'production', 'synthetic.enabled' => false]);
        $this->realMember(['email' => 'pat.lee@example.com']);

        $this->artisan('synthetic:check')
            ->expectsOutputToContain('Accounts with an @example.com email address: 1')
            ->assertExitCode(1);
    }

    /**
     * A database that cannot be read is reported, not taken as clean.
     *
     * Expects: exit code 1 and "could not be checked".
     */
    public function test_an_unreadable_database_fails(): void
    {
        config(['database.connections.broken' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none', 'username' => 'none', 'password' => '']]);
        $working = config('database.default');
        config(['database.default' => 'broken']);
        DB::purge('broken');

        $result = app(SyntheticDataCheck::class)->run('a test');

        config(['database.default' => $working]);

        $this->assertSame('The database could not be checked.', $result['error']);
    }

    /**
     * /devinfo says when the server was never checked, and offers the Check now button.
     */
    public function test_devinfo_says_when_never_checked(): void
    {
        $this->actingAs($this->developer())->get('/devinfo')
            ->assertOk()
            ->assertSee('Synthetic data')
            ->assertSee('Not checked yet on this server.')
            ->assertSee('Check now');
    }

    /**
     * Check now runs the check and /devinfo shows the result: the warning and the counts, and
     * no member's details.
     */
    public function test_check_now_shows_what_it_found(): void
    {
        $developer = $this->developer();
        $this->realMember(['first_name' => 'Quentin', 'email' => 'quentin.zebedee@example.com']);

        $this->actingAs($developer)->post('/devinfo/synthetic-check')->assertRedirect('/devinfo#synthetic-data');

        $this->actingAs($developer)->get('/devinfo')
            ->assertOk()
            ->assertSee('This database holds synthetic development data.')
            ->assertSee('Accounts with an @example.com email address')
            ->assertSee('the Check now button on /devinfo')
            ->assertDontSee('Quentin')
            ->assertDontSee('quentin.zebedee');
    }

    /**
     * Expects: "None found." on /devinfo after a clean check.
     */
    public function test_devinfo_shows_a_clean_result(): void
    {
        $developer = $this->developer();
        $this->artisan('synthetic:check')->assertExitCode(0);

        $this->actingAs($developer)->get('/devinfo')
            ->assertOk()
            ->assertSee('None found.')
            ->assertSee('the synthetic:check command');
    }

    /**
     * Only members with the developer tools permission (or superusers) may press Check now, and
     * guests are sent to log in.
     */
    public function test_check_now_needs_the_dev_tools_permission(): void
    {
        $this->post('/devinfo/synthetic-check')->assertRedirect('/login');
        $this->actingAs($this->realMember())->post('/devinfo/synthetic-check')->assertForbidden();
        $this->assertNull(app(SyntheticDataCheck::class)->last());
    }

    // A member with a real-looking email address and an ordinary password.
    public function realMember(array $overrides = []): User
    {
        $user = User::factory()->active()->create(array_merge([
            'email' => 'member'.uniqid().'@mail.test',
            'password' => bcrypt('not-the-dev-password'),
        ], $overrides));
        UserStatus::query()->create(['user_id' => $user->id, 'status' => UserStatus::STATUS_ACTIVE, 'updated_by' => 0]);

        return $user;
    }

    public function audit(string $tag): void
    {
        DB::table('audits')->insert(['event' => 'created', 'auditable_id' => 1, 'auditable_type' => User::class, 'tags' => $tag]);
    }

    public function markerFile(): void
    {
        File::ensureDirectoryExists($this->storage.'/devseed');
        file_put_contents($this->storage.'/'.DbWriter::MARKER, '{}');
    }

    // A member whose role holds only the developer tools permission.
    private function developer(): User
    {
        $user = $this->realMember();
        $role = Role::query()->create(['name' => 'Developers', 'description' => '']);
        RolePermission::query()->create(['role_id' => $role->id, 'object' => 'dev', 'operation' => 'tools']);
        UserRole::query()->create(['user_id' => $user->id, 'role_id' => $role->id]);

        return $user;
    }
}
