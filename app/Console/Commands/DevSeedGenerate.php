<?php

namespace App\Console\Commands;

use App\DevSeed\Runner;
use App\DevSeed\Sliders;
use App\DevSeed\SyntheticDataGuard;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Fills a development database with made-up (synthetic) lab history by simulating it hour by
 * hour, from the base seed's start date (or from where the last run stopped) up to now or a
 * given date. Development only: the synthetic data guard refuses production, and it never sends
 * mail or Slack messages. The Generate data page does the same through App\DevSeed\Runner.
 */
class DevSeedGenerate extends Command
{
    protected $signature = 'devseed:generate
        {--until= : Simulate up to this date or time, lab time (default: now)}
        {--days= : Simulate this many days from where the last run stopped}
        {--hours= : Simulate this many hours from where the last run stopped}
        {--seed= : Random seed (default: random_seed in devseed-config.php; the same seed gives the same history)}
        {--set=* : A slider value for this run, as name=value (the names are in the sliders block of devseed-config.php)}
        {--log= : Also write the log of what happened to this file}
        {--quiet-log : Do not print what happened, only progress}';

    protected $description = 'Simulate the lab hour by hour to fill a development database (development only)';

    public function handle(): int
    {
        if ($problems = SyntheticDataGuard::problems()) {
            $this->error('devseed:generate refused: it only writes to a synthetic development database.');
            foreach ($problems as $problem) {
                $this->line("  - $problem");
            }

            return self::FAILURE;
        }

        $runner = new Runner;
        $settings = $runner->settings();
        $tz = $settings['lab']['timezone'];

        $sliders = [];
        foreach ((array) $this->option('set') as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, null);
            if (! array_key_exists($name, Sliders::definitions($settings)) || ! is_numeric($value)) {
                $this->error("Unknown slider or value: $pair. Sliders: ".implode(', ', array_keys(Sliders::definitions($settings))).'.');

                return self::FAILURE;
            }
            $sliders[$name] = (float) $value;
        }

        try {
            ['from' => $from, 'until' => $until] = $runner->window($this->option('until'),
                $this->option('days') ? (int) $this->option('days') : null,
                $this->option('hours') ? (int) $this->option('hours') : null);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($until <= $from) {
            $this->info('Nothing to do: the database is already simulated up to '.$from->setTimezone($tz)->format('Y-m-d H:00').' lab time.');

            return self::SUCCESS;
        }

        $seed = (int) ($this->option('seed') ?? $settings['random_seed']);
        $logFile = $this->option('log') ? fopen($this->option('log'), 'a') : null;
        $quiet = (bool) $this->option('quiet-log');
        $lastDay = null;
        // The log file gets a day's lines only once the next day starts (the simulator saves each
        // day as it ends), so a run that stops part way never leaves lines for a day it rolled back.
        $pending = [];
        $out = function (string $line) use ($logFile, $quiet, &$lastDay, &$pending) {
            if ($logFile) {
                if ($pending && substr($pending[0], 0, 10) !== substr($line, 0, 10)) {
                    fwrite($logFile, implode("\n", $pending)."\n");
                    $pending = [];
                }
                $pending[] = $line;
            }
            if (! $quiet) {
                $this->line($line);
            } elseif (substr($line, 0, 7) !== $lastDay) {
                $lastDay = substr($line, 0, 7);
                $this->line("  $lastDay ...");
            }
        };

        $this->info(sprintf('Simulating %s to %s (lab time), seed %d', $from->setTimezone($tz)->format('Y-m-d H:00'),
            $until->setTimezone($tz)->format('Y-m-d H:00'), $seed));
        if ($sliders) {
            $this->info('Sliders: '.collect($sliders)->map(fn ($v, $k) => "$k=$v")->implode(', '));
        }
        try {
            $result = $runner->run($from, $until, $seed, $sliders, $out);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Done in %.0f s: %d things happened. Members now: %s.', $result['seconds'], $result['lines'], $result['members']));
        if ($logFile) {
            if ($pending) {
                fwrite($logFile, implode("\n", $pending)."\n");
            }
            fclose($logFile);
        }

        return self::SUCCESS;
    }
}
