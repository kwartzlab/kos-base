<?php

namespace App\Console\Commands;

use App\DevSeed\Calibration;
use App\DevSeed\NullWriter;
use App\DevSeed\Simulator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Runs the simulation in memory from the base seed (no database writes) and compares what comes
 * out with the measured statistics in devseed-config.php. With --write it tunes the settings
 * marked CALIBRATED until the main measures land near their targets, and saves the tuned values
 * in devseed-calibrated.php.
 */
class DevSeedCalibrate extends Command
{
    protected $signature = 'devseed:calibrate
        {--until=2026-11-16 : Simulate up to this date (the statistics were measured on 2026-11-16)}
        {--seed= : Random seed (default: random_seed in devseed-config.php)}
        {--write : Tune the CALIBRATED settings and save them to devseed-calibrated.php}
        {--rounds=6 : Tuning rounds with --write}
        {--sample= : Also print the log of this many days from this date, e.g. --sample=2024-10-08:3}';

    protected $description = 'Compare a simulated history with the real statistics, and optionally tune the simulation';

    private const DAMPING = 0.6;

    // setting => [measure it steers, how strongly (exponent; 'log' for a survival share, which
    // falls as e^-scale), lowest, highest]
    private const TUNE = [
        'keenness_scale' => ['visit days a year, p50', 1.0, 0.2, 5],
        'mood_spread' => ['active members who visit in a month', -1.0, 0, 3],
        'training_chance_per_hour' => ['admitted members who get trained', 1.5, 0.001, 0.5],
        'team_join_per_visit' => ['active members on a team', 1.2, 0.0001, 0.1],
        'leave_scale' => ['still members after 24 months', 'log', 0.2, 8],
        'leave_after_2_years' => ['still members after 36 months', 'log', 0.05, 3],
        'hiatus_scale' => ['hiatus starts per member-year', 1.0, 0.2, 5],
        'new_trainer_chance_per_hour' => ['trainers per tool, mean', 1.0, 0.00001, 0.05],
    ];

    public function handle(): int
    {
        $dataDir = database_path('seeders/data');
        $settings = Simulator::settings($dataDir);
        $seed = (int) ($this->option('seed') ?? $settings['random_seed']);
        $tune = [];
        foreach (array_keys(self::TUNE) as $k) {
            $tune[$k] = $settings['simulation'][$k];
        }

        $rounds = $this->option('write') ? max(1, (int) $this->option('rounds')) : 1;
        for ($round = 1; $round <= $rounds; $round++) {
            $started = microtime(true);
            [$sim, $measures] = $this->simulate($dataDir, $settings, $tune, $seed);
            $this->info(sprintf('Round %d (%.0f s): %s', $round, microtime(true) - $started,
                collect($tune)->map(fn ($v, $k) => "$k=".self::fmt($v))->implode(', ')));
            if ($round === $rounds) {
                break;
            }
            foreach (self::TUNE as $k => [$measure, $power, $lo, $hi]) {
                [$got, $want] = $measures[$measure];
                // each round is a new random history, so move only part of the way (DAMPING)
                if ($got > 0 && $want > 0 && $got < 1 && $power === 'log') {
                    $tune[$k] = max($lo, min($hi, $tune[$k] * (log($want) / log($got)) ** self::DAMPING));
                } elseif ($got > 0 && $want > 0 && $power !== 'log') {
                    $tune[$k] = max($lo, min($hi, $tune[$k] * ($want / $got) ** (self::DAMPING / $power)));
                }
            }
        }

        $this->line('* For reference, not tuned: the real figure includes members from before 2018.');
        $this->table(['Measure', 'Simulated', 'Real', 'Off by'], collect($measures)->map(function ($m, $name) {
            [$got, $want] = $m;
            $share = ($m[2] ?? null) === 'share';
            $f = fn ($v) => $v === null ? '-' : ($share ? sprintf('%.1f%%', $v * 100) : self::fmt($v));

            return [$name, $f($got), $f($want), $got !== null && $want ? sprintf('%+.0f%%', ($got / $want - 1) * 100) : ''];
        })->values()->all());

        if ($this->option('write')) {
            $file = $dataDir.'/devseed-calibrated.php';
            $body = "<?php\n\n// Written by `php artisan devseed:calibrate --write` on ".date('Y-m-d')
                ." (seed $seed, to {$this->option('until')}).\n// These override the matching 'simulation' settings in devseed-config.php.\n"
                ."// Delete this file to go back to the starting guesses.\n\nreturn [\n";
            foreach ($tune as $k => $v) {
                $body .= "    '$k' => ".self::fmt($v).",\n";
            }
            file_put_contents($file, $body."];\n");
            $this->info("Saved $file");
        }

        return self::SUCCESS;
    }

    private function simulate(string $dataDir, array $settings, array $tune, int $seed): array
    {
        $sample = $this->option('sample');
        [$sampleFrom, $sampleDays] = $sample ? array_pad(explode(':', $sample), 2, 1) : [null, 0];
        $sampleUntil = $sampleFrom ? date('Y-m-d', strtotime("$sampleFrom +$sampleDays days")) : null;
        $out = function (string $line) use ($sampleFrom, $sampleUntil) {
            $d = substr($line, 0, 10);
            if ($sampleFrom && $d >= $sampleFrom && $d < $sampleUntil) {
                $this->line($line);
            }
        };
        $founders = count(require $dataDir.'/founders.php');
        $sim = new Simulator(new NullWriter($founders + 1), $dataDir, $out);
        $sim->override($tune);
        $sim->loadBaseFiles();
        $tz = $settings['lab']['timezone'];
        $sim->run(CarbonImmutable::parse($settings['start_date'].' 00:00', $tz)->utc(),
            CarbonImmutable::parse($this->option('until').' 00:00', $tz)->utc(), $seed);

        return [$sim, (new Calibration($sim, $this->option('until')))->measures()];
    }

    private static function fmt(float|int $v): string
    {
        return $v == (int) $v && abs($v) >= 1 ? (string) (int) $v : rtrim(rtrim(sprintf('%.5f', $v), '0'), '.');
    }
}
