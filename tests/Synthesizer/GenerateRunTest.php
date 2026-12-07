<?php

namespace Tests\Synthesizer;

use App\DevSeed\DbWriter;
use App\DevSeed\Runner;
use App\Models\User;
use App\Models\UserFlag;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\UsesSyntheticDatabase;
use Tests\TestCase;

/**
 * The generator's run (App\DevSeed\Runner, behind devseed:generate and the Generate data page),
 * on the real base seed: what it writes, how its records are marked as synthetic, where the next
 * run starts, and that only one job runs at a time. Added with the synthetic data tools in
 * December 2026.
 *
 * Why: the rollback tool finds synthetic records only by these marks (tagged audit entries and
 * tagged swipes). An unmarked synthetic record would survive a rollback as garbage; a real record
 * marked by mistake would be deleted with the synthetic data.
 */
final class GenerateRunTest extends TestCase
{
    use RefreshDatabase;
    use UsesSyntheticDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSyntheticDatabase();
    }

    /**
     * A first run starts on the configured start date, and simulating its first week writes
     * swipes and audit entries that all carry the synthetic marks; the marker records where it
     * stopped.
     *
     * Why: every generated record must be findable later, and the next run must carry on from
     * exactly where this one stopped.
     */
    public function test_a_run_marks_everything_it_writes_as_synthetic(): void
    {
        $runner = new Runner;
        $from = $runner->nextHour();
        $this->assertSame('2018-01-01 05:00', $from->format('Y-m-d H:i'), 'midnight lab time, in UTC');
        $baseAudits = DB::table('audits')->count();

        $result = $runner->run($from, $from->addDays(7), 20180101, [], fn () => null);

        $this->assertGreaterThan(0, $result['lines']);
        $swipes = DB::table('authentications')->count();
        $this->assertGreaterThan(0, $swipes, 'founders come in during the first week');
        $this->assertSame($swipes, DB::table('authentications')->where('meta_data', DbWriter::SWIPE_META)->count());
        $this->assertGreaterThan($baseAudits, DB::table('audits')->count());
        $this->assertSame(0, DB::table('audits')->whereNull('tags')->count(), 'every audit entry is base seed or generated');
        $this->assertSame($from->addDays(7)->subHour()->format('Y-m-d H:i'), DbWriter::readMarker()->format('Y-m-d H:i'));
        $this->assertSame($from->addDays(7)->format('Y-m-d H:i'), $runner->nextHour()->format('Y-m-d H:i'));
    }

    /**
     * A run that ends in the middle of a Tuesday open night clears the building: everyone who
     * arrived leaves, either during the run or in its last minute.
     *
     * Why: visits live only in the generator's memory, so the next run starts with nobody in the
     * building.
     */
    public function test_a_run_ends_with_the_building_cleared(): void
    {
        $runner = new Runner;
        $from = $runner->nextHour();
        $lines = [];
        // 2018-01-02 is a Tuesday: founders are in for the open night at 20:00
        $until = CarbonImmutable::parse('2018-01-02 20:00', $runner->timezone())->utc();
        $runner->run($from, $until, 20180101, [], function ($line) use (&$lines) {
            $lines[] = $line;
        });

        $arrived = count(preg_grep('/ (arrives( by bike)? through|comes in with another member)/', $lines));
        $cleared = preg_grep('/the building is cleared$/', $lines);
        $this->assertGreaterThan(0, $arrived);
        $this->assertNotEmpty($cleared, 'some founders were still in at 20:00');
        $this->assertSame($arrived, count(preg_grep('/ leaves(:|$)/', $lines)), 'everyone who came in left');
        foreach ($cleared as $line) {
            $this->assertStringStartsWith('2018-01-02 19:59', $line);
        }
    }

    /**
     * An audit entry written outside a simulated day (as a developer using kOS would) is not
     * tagged as synthetic, even right after a run in the same process.
     *
     * Why: real records must never be mistaken for synthetic ones and removed by a rollback.
     */
    public function test_records_made_outside_a_simulated_day_stay_real(): void
    {
        $runner = new Runner;
        $from = $runner->nextHour();
        $runner->run($from, $from->addDay(), 20180101, [], fn () => null);

        config(['audit.console' => true]);
        UserFlag::query()->create(['user_id' => 1, 'flag' => 'keys_disabled']);

        $this->assertSame(1, DB::table('audits')->whereNull('tags')->where('auditable_type', UserFlag::class)->count());
    }

    /**
     * The window to generate is capped at the current hour, whatever is asked for.
     *
     * Why: the simulation must never write records dated in the future.
     */
    public function test_the_window_never_reaches_past_now(): void
    {
        $window = (new Runner)->window('2099-01-01');

        $this->assertEquals(CarbonImmutable::now('UTC')->startOfHour(), $window['until']);
    }

    /**
     * While one synthetic data job holds the lock, a second one is refused.
     *
     * Why: a generate and a rollback running together would interleave their writes.
     */
    public function test_only_one_job_runs_at_a_time(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Another generate or rollback is running');

        Runner::exclusively(fn () => Runner::exclusively(fn () => null));
    }

    /**
     * The command takes slider values with --set and refuses an unknown slider name.
     *
     * Why: the command line and the page must be able to run with the same settings.
     */
    public function test_the_command_takes_slider_values(): void
    {
        $this->artisan('devseed:generate', ['--hours' => 30, '--set' => ['growth=6'], '--quiet-log' => true])
            ->expectsOutputToContain('Sliders: growth=6')
            ->assertSuccessful();

        $this->artisan('devseed:generate', ['--hours' => 1, '--set' => ['speed=11']])
            ->expectsOutputToContain('Unknown slider or value: speed=11')
            ->assertFailed();
    }

    /**
     * A database that has generated data but has lost its marker is refused rather than
     * generated over.
     *
     * Why: starting again from the start date would duplicate years of history.
     */
    public function test_generated_data_without_a_marker_is_refused(): void
    {
        $runner = new Runner;
        $from = $runner->nextHour();
        $runner->run($from, $from->addDays(7), 20180101, [], fn () => null);
        $this->assertGreaterThan(0, DB::table('authentications')->count(), 'the week generated something');
        DbWriter::forgetMarker();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no record of where the last run stopped');
        $runner->nextHour();
    }

    // Founder 1 exists in every test here (the base seed is loaded).
    public function test_the_base_seed_loads(): void
    {
        $this->assertSame('hannah.brooks@example.com', User::query()->find(1)->email);
        $this->assertSame(28, DB::table('users')->count());
    }
}
