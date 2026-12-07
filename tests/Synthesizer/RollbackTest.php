<?php

namespace Tests\Synthesizer;

use App\DevSeed\DbWriter;
use App\DevSeed\Rollback;
use App\DevSeed\RollbackRefused;
use App\DevSeed\Runner;
use App\DevSeed\SyntheticDataRefused;
use App\Models\Key;
use App\Models\User;
use App\Models\UserFlag;
use App\Models\UserStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\UsesSyntheticDatabase;
use Tests\TestCase;

/**
 * Rolling a development database back to the start of a day (App\DevSeed\Rollback, behind
 * devseed:rollback and the Roll back data page), added with the synthetic data tools in December
 * 2026. Each test generates real history from the base seed (January to May 2018), takes a
 * snapshot, generates more, and rolls back.
 *
 * Why: the rollback deletes and rewrites rows in nearly every table. It must put the database back
 * exactly as it was, remove real records only when the developer lets it (or when they cannot exist
 * without what is removed), and never leave a record pointing at a removed one.
 */
final class RollbackTest extends TestCase
{
    use RefreshDatabase;
    use UsesSyntheticDatabase;

    private Runner $runner;

    private string $tz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useSyntheticDatabase();
        $this->runner = new Runner;
        $this->tz = $this->runner->timezone();
        $this->generateUntil('2018-05-01');
    }

    /**
     * Generating two more months and rolling back to the day they started gives back exactly the
     * database as it was, row for row in every table; the next run starts on that day.
     *
     * Why: this is the promise of the tool: regenerate the same stretch again and again.
     */
    public function test_a_rollback_gives_back_exactly_the_database_before(): void
    {
        $before = $this->snapshot();
        $this->generateUntil('2018-07-01');
        $this->assertNotEquals($before, $this->snapshot(), 'two months of history changed the database');

        $plan = (new Rollback($this->runner))->execute('2018-05-01');

        $this->assertGreaterThan(0, $plan['synthetic']['records']);
        $this->assertGreaterThan(0, $plan['synthetic']['changes'], 'updates or deletions were undone too');
        $this->assertGreaterThan(0, $plan['done']['reverted'] + $plan['done']['restored']);
        $this->assertSame([], $plan['real']);
        $this->assertEquals($before, $this->snapshot());
        $this->assertSame('2018-05-01 00:00', $this->runner->nextHour()->setTimezone($this->tz)->format('Y-m-d H:i'));
    }

    /**
     * The whole rollback day goes, from midnight lab time: here a change the generator made at
     * 01:30 (as its nightly changes are), which kOS stores in lab time while swipes are in UTC.
     *
     * Why: comparing in the wrong timezone would leave the first hours of the day behind.
     */
    public function test_the_rollback_day_goes_from_midnight_lab_time(): void
    {
        $this->generateUntil('2018-07-01');
        // A status the generator added after the start of the window, moved to 01:30 of its day.
        $status = DB::table('audits')->where('tags', DbWriter::TAG)->where('auditable_type', UserStatus::class)
            ->where('event', 'created')->where('created_at', '>=', '2018-05-02 00:00:00')->orderBy('id')->first();
        $date = substr($status->created_at, 0, 10);
        DB::table('audits')->where('id', $status->id)->update(['created_at' => "$date 01:30:00"]);

        (new Rollback($this->runner))->execute($date);

        $this->assertFalse(DB::table('audits')->where('id', $status->id)->exists());
        $this->assertFalse(DB::table('user_statuses')->where('id', $status->auditable_id)->exists());
        $this->assertSame(0, DB::table('audits')->where('tags', DbWriter::TAG)->where('created_at', '>=', "$date 00:00:00")->count());
        $this->assertSame(0, DB::table('authentications')->where('created_at', '>=', $this->utc($date))->count());
        $this->assertGreaterThan(0, DB::table('authentications')->where('created_at', '<', $this->utc($date))->count());
    }

    /**
     * Real records made after the rollback day are listed and removed by default; one the developer
     * keeps stays (the example: a flag set by hand on a member who joined long before).
     *
     * Why: the developer decides about their own test records; nothing real goes unasked-for
     * except by default, and the default is a clean database.
     */
    public function test_real_records_are_removed_unless_kept(): void
    {
        $this->generateUntil('2018-06-01');
        $flag = $this->asDeveloper(fn () => UserFlag::query()->create(['user_id' => 20, 'flag' => 'keys_disabled']));
        $key = $this->asDeveloper(fn () => Key::query()->create(['user_id' => 21, 'rfid' => md5('real-fob'), 'description' => 'Hand-made fob']));
        $rollback = new Rollback($this->runner);

        $plan = $rollback->plan('2018-05-01');
        $flagKey = 'audit:'.UserFlag::class.':'.$flag->id;
        $this->assertArrayHasKey($flagKey, $plan['real']);
        $this->assertTrue($plan['real'][$flagKey]['remove'], 'removed by default');
        $this->assertFalse($plan['real'][$flagKey]['locked']);

        $rollback->execute('2018-05-01', 'synthetic', [$flagKey]);

        $this->assertTrue(DB::table('user_flags')->where('id', $flag->id)->exists(), 'kept as asked');
        $this->assertFalse(DB::table('keys')->where('id', $key->id)->exists(), 'not kept, so removed');
        $this->assertSame(0, DB::table('audits')->where('auditable_type', Key::class)->where('auditable_id', $key->id)->count());
    }

    /**
     * A real record that cannot exist without a removed member is locked: always removed, even
     * when the developer asks to keep it.
     *
     * Why: keeping it would leave a record about a member who no longer exists.
     */
    public function test_a_real_record_about_a_removed_member_must_go(): void
    {
        $this->generateUntil('2018-06-01');
        $newcomer = (int) DB::table('audits')->where('tags', DbWriter::TAG)->where('auditable_type', User::class)
            ->where('event', 'created')->where('created_at', '>=', $this->utc('2018-05-01'))->value('auditable_id');
        $this->assertGreaterThan(28, $newcomer, 'someone applied in May 2018');
        $flag = $this->asDeveloper(fn () => UserFlag::query()->create(['user_id' => $newcomer, 'flag' => 'keys_disabled']));
        $flagKey = 'audit:'.UserFlag::class.':'.$flag->id;
        $rollback = new Rollback($this->runner);

        $item = $rollback->plan('2018-05-01')['real'][$flagKey];
        $this->assertTrue($item['locked']);
        $this->assertStringContainsString('being removed', $item['reason']);

        $rollback->execute('2018-05-01', 'synthetic', [$flagKey]);
        $this->assertFalse(DB::table('user_flags')->where('id', $flag->id)->exists());
        $this->assertFalse(DB::table('users')->where('id', $newcomer)->exists());
    }

    /**
     * Going back in time removes every record from that day on, real ones included, whatever the
     * developer asked to keep.
     *
     * Why: a clean slate as of that day, without wiping and reloading the database.
     */
    public function test_going_back_in_time_removes_everything(): void
    {
        $before = $this->snapshot();
        $this->generateUntil('2018-06-01');
        $flag = $this->asDeveloper(fn () => UserFlag::query()->create(['user_id' => 20, 'flag' => 'keys_disabled']));

        (new Rollback($this->runner))->execute('2018-05-01', 'everything', ['audit:'.UserFlag::class.':'.$flag->id]);

        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * A rollback that would leave a record pointing at a removed one is undone as a whole and the
     * records are named: here a kept real swipe made with a hand-made fob that is being removed.
     *
     * Why: the database must never be left with garbage; a half-done rollback would be worse.
     */
    public function test_a_rollback_that_would_leave_garbage_changes_nothing(): void
    {
        $this->generateUntil('2018-06-01');
        $key = $this->asDeveloper(fn () => Key::query()->create(['user_id' => 21, 'rfid' => md5('real-fob'), 'description' => 'Hand-made fob']));
        DB::table('authentications')->insert(['gatekeeper_id' => 1, 'rfid' => md5('real-fob'), 'result' => 'allow', 'key_id' => $key->id,
            'user_id' => 21, 'meta_data' => null, 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->snapshot();

        try {
            (new Rollback($this->runner))->execute('2018-05-01', 'synthetic', ['rows:authentications:other']);
            $this->fail('The rollback went ahead.');
        } catch (RollbackRefused $e) {
            $this->assertArrayHasKey('authentications.key_id', $e->orphans);
        }
        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * Only days within the generated history can be rolled back to.
     *
     * Why: before the start date there is only the base seed; after the last generated hour there
     * is nothing synthetic to remove.
     */
    public function test_only_generated_days_can_be_rolled_back_to(): void
    {
        $rollback = new Rollback($this->runner);

        foreach (['2017-12-31' => 'cannot be rolled back further', '2018-05-02' => 'Nothing has been generated on or after',
            '2018-02-30' => 'Not a date'] as $date => $message) {
            try {
                $rollback->plan($date);
                $this->fail("$date was accepted.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /**
     * The rollback asks the synthetic data guard first, and refuses outside an allowed environment.
     *
     * Why: it deletes records, so it is the tool that must least of all reach production.
     */
    public function test_the_rollback_refuses_where_the_guard_does(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(SyntheticDataRefused::class);
        (new Rollback($this->runner))->execute('2018-04-01');
    }

    // Generates from where the last run stopped up to the start of $date (lab time).
    private function generateUntil(string $date): void
    {
        $from = $this->runner->nextHour();
        $this->runner->run($from, CarbonImmutable::parse($date, $this->tz)->utc(), 20180101, [], fn () => null);
    }

    // Runs $make as a developer using kOS: audited like a real request, not tagged.
    private function asDeveloper(callable $make): mixed
    {
        config(['audit.console' => true]);
        $this->actingAs(User::query()->find(8));

        return tap($make(), fn () => config(['audit.console' => false]));
    }

    private function utc(string $date): string
    {
        return CarbonImmutable::parse($date, $this->tz)->utc()->format('Y-m-d H:i:s');
    }

    // Every row of every table with an id, by table.
    private function snapshot(): array
    {
        $tables = [];
        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (in_array($table, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'password_reset_tokens'], true)
                || ! Schema::hasColumn($table, 'id')) {
                continue;
            }
            $tables[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        }
        ksort($tables);

        return $tables;
    }
}
