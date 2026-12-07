<?php

namespace Tests\Feature\Http\Controllers;

use App\DevSeed\DbWriter;
use App\DevSeed\Runner;
use App\Models\User;
use App\Models\UserFlag;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesSyntheticDatabase;
use Tests\TestCase;

/**
 * The Roll back data page (/dev/rollback) and devseed:rollback, added with the synthetic data tools
 * in December 2026: who can use them, the preview, keeping a real record by unticking it, and the
 * refusals. What a rollback does to the data is covered by RollbackTest.
 *
 * Why: the rollback deletes records, so it must be reachable only by developers, never in
 * production, and must do exactly what the preview showed and the developer ticked.
 */
final class SyntheticDataRollbackTest extends TestCase
{
    use RefreshDatabase;
    use UsesSyntheticDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSyntheticDatabase();
        $runner = new Runner;
        $runner->run($runner->nextHour(), CarbonImmutable::parse('2018-03-01', $runner->timezone())->utc(), 20180101, [], fn () => null);
    }

    /**
     * A developer sees how far the history is generated, and a preview of a rollback: the
     * synthetic records that go and the real records made since, ticked for removal.
     *
     * Why: the developer must see what will go before anything does.
     */
    public function test_a_developer_previews_a_rollback(): void
    {
        $flag = $this->realFlag();

        $this->actingAs($this->developer())->get('/dev/rollback?date=2018-02-01')
            ->assertOk()
            ->assertSee('2018-02-28 23:00')
            ->assertSee('Synthetic data from 2018-02-01 on')
            ->assertSee('UserFlag #'.$flag->id)
            ->assertSee('value="audit:'.UserFlag::class.':'.$flag->id.'"', false)
            ->assertSee('Roll back to the start of 2018-02-01');
    }

    /**
     * Rolling back from the page removes the synthetic data from that day and keeps a real record
     * the developer unticked.
     *
     * Why: the page must do what the developer ticked, no more and no less.
     */
    public function test_a_rollback_from_the_page_keeps_what_was_unticked(): void
    {
        $flag = $this->realFlag();
        $key = 'audit:'.UserFlag::class.':'.$flag->id;

        $this->actingAs($this->developer())->post('/dev/rollback', ['date' => '2018-02-01', 'mode' => 'synthetic', 'shown' => [$key], 'remove' => []])
            ->assertRedirect('/dev/rollback')
            ->assertSessionHas('rollback_done');

        $this->assertTrue(DB::table('user_flags')->where('id', $flag->id)->exists());
        $this->assertSame(0, DB::table('audits')->where('tags', DbWriter::TAG)->where('created_at', '>=', '2018-02-01 00:00:00')->count());
        $this->assertSame('2018-02-01 00:00', (new Runner)->nextHour()->setTimezone('America/Toronto')->format('Y-m-d H:i'));
    }

    /**
     * A day outside the generated history is refused with the reason, and nothing changes.
     *
     * Why: the page must explain instead of failing or doing something unexpected.
     */
    public function test_a_day_outside_the_history_is_refused(): void
    {
        $audits = DB::table('audits')->count();

        $this->actingAs($this->developer())->post('/dev/rollback', ['date' => '2018-03-05', 'mode' => 'synthetic'])
            ->assertRedirect()
            ->assertSessionHas('rollback_error', fn ($m) => str_contains($m, 'Nothing has been generated on or after 2018-03-05'));
        $this->assertSame($audits, DB::table('audits')->count());
    }

    /**
     * Without the developer tools permission the page and the rollback are refused; in production
     * they do not exist.
     *
     * Why: only developers may remove data, and never in production.
     */
    public function test_others_are_refused_and_production_has_no_page(): void
    {
        $member = User::query()->find(20);
        $this->actingAs($member)->get('/dev/rollback')->assertForbidden();
        $this->actingAs($member)->post('/dev/rollback', ['date' => '2018-02-01', 'mode' => 'synthetic'])->assertForbidden();

        $this->app['env'] = 'production';
        $this->actingAs(User::query()->find(8))->get('https://localhost/dev/rollback')->assertNotFound();
    }

    /**
     * The command lists the real records with their keys, rolls back with --force, and keeps a
     * record named with --keep.
     *
     * Why: the command line must offer the same choices as the page.
     */
    public function test_the_command_rolls_back_and_keeps_what_is_named(): void
    {
        $flag = $this->realFlag();
        $key = 'audit:'.UserFlag::class.':'.$flag->id;

        $this->artisan('devseed:rollback', ['--to' => '2018-02-01', '--keep' => [$key], '--force' => true])
            ->expectsOutputToContain('[KEEP] UserFlag #'.$flag->id)
            ->expectsOutputToContain('The next run starts on 2018-02-01')
            ->assertSuccessful();

        $this->assertTrue(DB::table('user_flags')->where('id', $flag->id)->exists());
    }

    /**
     * The command refuses outside an allowed environment, and without a day.
     *
     * Why: the command line is an entry point of its own.
     */
    public function test_the_command_refuses(): void
    {
        $this->artisan('devseed:rollback')->expectsOutputToContain('--to=YYYY-MM-DD')->assertFailed();

        $this->app['env'] = 'production';
        $this->artisan('devseed:rollback', ['--to' => '2018-02-01', '--force' => true])
            ->expectsOutputToContain('refused')
            ->assertFailed();
    }

    // A flag a developer set by hand (a real record) on founder 20.
    private function realFlag(): UserFlag
    {
        config(['audit.console' => true]);
        $this->actingAs(User::query()->find(8));
        $flag = UserFlag::query()->create(['user_id' => 20, 'flag' => 'keys_disabled']);
        config(['audit.console' => false]);

        return $flag;
    }

    // Founder 1, Hannah Brooks: the base seed's testing persona, a Developer and not a superuser.
    private function developer(): User
    {
        $hannah = User::query()->find(1);
        $this->assertTrue($hannah->is_allowed('dev', 'tools') && ! $hannah->is_superuser());

        return $hannah;
    }
}
