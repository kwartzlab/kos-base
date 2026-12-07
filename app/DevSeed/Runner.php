<?php

namespace App\DevSeed;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Runs the generator for one time window: the work behind both `devseed:generate` and the
 * Generate data page. Works out the window from where the last run stopped, applies the page's
 * sliders, holds the lock so only one synthetic data job runs at a time, and asks the guard
 * before anything is written.
 */
final class Runner
{
    public function __construct(private ?string $dataDir = null)
    {
        $this->dataDir ??= database_path('seeders/data');
    }

    public function dataDir(): string
    {
        return $this->dataDir;
    }

    /** The settings from the data files (the config with the calibrated values). */
    public function settings(): array
    {
        return Simulator::settings($this->dataDir);
    }

    public function timezone(): string
    {
        return $this->settings()['lab']['timezone'];
    }

    /**
     * Where the next run starts (UTC): the hour after the last generated one, or the configured
     * start date on a database that has only the base seed.
     *
     * @throws RuntimeException when the database is not ready for the generator
     */
    public function nextHour(): CarbonImmutable
    {
        $from = DbWriter::readMarker()?->addHour();
        if ($from !== null) {
            return $from;
        }
        if (DB::table('audits')->where('tags', DbWriter::TAG)->exists()
            || DB::table('authentications')->where('meta_data', DbWriter::SWIPE_META)->exists()) {
            throw new RuntimeException('This database has generated data but no record of where the last run stopped '
                .'(storage/app/devseed/marker.json). Reload the base seed to start again.');
        }
        if (! DB::table('users')->exists()) {
            throw new RuntimeException('No founders found: load the base seed first (database/seeders/data/base-seed.sql).');
        }
        $s = $this->settings();

        return CarbonImmutable::parse($s['start_date'].' 00:00', $s['lab']['timezone'])->utc();
    }

    /**
     * The window to generate: from nextHour() to $until (lab time), or for a number of days or
     * hours, or up to now. Both ends are whole hours, UTC. If until is not after from, there is
     * nothing to do.
     *
     * @return array{from: CarbonImmutable, until: CarbonImmutable}
     */
    public function window(?string $until = null, ?int $days = null, ?int $hours = null): array
    {
        $from = $this->nextHour();
        $tz = $this->timezone();
        if ($hours) {
            $end = $from->addHours($hours);
        } elseif ($days) {
            $end = $from->setTimezone($tz)->addDays($days)->utc();
        } elseif ($until) {
            $end = CarbonImmutable::parse($until, $tz)->utc();
        } else {
            $end = CarbonImmutable::now('UTC');
        }
        // Never past the current hour: the simulation does not write the future.
        $end = min($end, CarbonImmutable::now('UTC'))->startOfHour();

        return ['from' => $from, 'until' => $end];
    }

    /** The page warns before a run longer than this many days. */
    public function warnDays(): int
    {
        return (int) ($this->settings()['web_warn_days'] ?? 14);
    }

    /**
     * Simulates [from, until) into the database. $out gets each line of the log as it happens.
     *
     * @param  array<string, mixed>  $sliders  the page's slider values (unknown or unmoved ones change nothing)
     * @return array{lines: int, seconds: float, members: string}
     */
    public function run(CarbonImmutable $from, CarbonImmutable $until, int $seed, array $sliders, callable $out): array
    {
        return self::exclusively(function () use ($from, $until, $seed, $sliders, $out) {
            SyntheticDataGuard::assertSafe();
            config(['mail.default' => 'array', 'logging.channels.slack.level' => 'emergency']);

            $lines = 0;
            $count = function (string $line) use (&$lines, $out) {
                $lines++;
                $out($line);
            };
            $started = microtime(true);
            $audit = ['audit.console' => config('audit.console'), 'audit.timestamps' => config('audit.timestamps')];
            $settings = Sliders::apply($this->settings(), $sliders);
            $sim = new Simulator(new DbWriter($this->dataDir.'/placeholder-photo.png'), $this->dataDir, $count, $settings);
            try {
                $sim->loadDatabase($from->setTimezone($this->timezone())->toDateString());
                $sim->run($from, $until, $seed);
            } catch (Throwable $e) {
                // The day in progress is not kept; the marker still names the last finished day.
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                throw $e;
            } finally {
                config($audit);
                DbWriter::stopTagging();
                Carbon::setTestNow();
                \Illuminate\Support\Carbon::setTestNow();
                CarbonImmutable::setTestNow();
            }

            return [
                'lines' => $lines,
                'seconds' => microtime(true) - $started,
                'members' => DB::table('users')->groupBy('status')->selectRaw('status, COUNT(*) n')->orderByDesc('n')->get()
                    ->map(fn ($r) => "$r->n $r->status")->implode(', '),
            ];
        });
    }

    /**
     * Runs $job while holding the synthetic data lock, so a generate and a rollback (from the
     * page or the command line) never run at the same time.
     *
     * @throws RuntimeException when another job holds the lock
     */
    public static function exclusively(callable $job): mixed
    {
        File::ensureDirectoryExists(storage_path('app/devseed'));
        $handle = fopen(storage_path('app/devseed/run.lock'), 'c');
        if (! $handle || ! flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another generate or rollback is running on this server. Try again when it has finished.');
        }
        try {
            return $job();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
