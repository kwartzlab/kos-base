<?php

namespace App\Console\Commands;

use App\DevSeed\Rollback;
use App\DevSeed\Runner;
use App\DevSeed\SyntheticDataGuard;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Rolls a development database back to the start of a day (lab time), so the generator can run
 * that stretch again with other settings. Development only. The Roll back data page does the same
 * through App\DevSeed\Rollback.
 */
class DevSeedRollback extends Command
{
    protected $signature = 'devseed:rollback
        {--to= : The day to roll back to (YYYY-MM-DD, lab time); everything from its start is removed}
        {--everything : Go back in time: remove real records too, not only synthetic ones}
        {--keep=* : A real record to keep (a key from the list this command prints)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Remove synthetic data from a day on, so it can be generated again (development only)';

    public function handle(): int
    {
        if ($problems = SyntheticDataGuard::problems()) {
            $this->error('devseed:rollback refused: it only changes a synthetic development database.');
            foreach ($problems as $problem) {
                $this->line("  - $problem");
            }

            return self::FAILURE;
        }
        if (! $this->option('to')) {
            $this->error('Give the day to roll back to: --to=YYYY-MM-DD.');

            return self::FAILURE;
        }
        $mode = $this->option('everything') ? 'everything' : 'synthetic';
        $rollback = new Rollback(new Runner);
        try {
            $plan = $rollback->plan($this->option('to'), $mode);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $keep = (array) $this->option('keep');

        $s = $plan['synthetic'];
        $this->info(($mode === 'everything' ? 'Going back in time' : 'Rolling back synthetic data').' to the start of '.$plan['date'].' (lab time).');
        $this->line(sprintf('Synthetic: %d records (%d members), %d changes undone, %d swipes.', $s['records'], $s['members'], $s['changes'], $s['swipes']));
        if ($plan['real']) {
            $this->line('Real records made since:');
            foreach ($plan['real'] as $key => $item) {
                $state = $item['locked'] || ! in_array($key, $keep, true) ? 'remove' : 'KEEP';
                $this->line(sprintf('  [%s] %s (%s)%s', $state, $item['label'], $item['detail'], $item['reason'] ? ' - '.$item['reason'] : ''));
                $this->line("         key: $key");
            }
        }
        if (! $this->option('force') && ! $this->confirm('Go ahead?')) {
            $this->line('Nothing changed.');

            return self::SUCCESS;
        }

        try {
            $result = $rollback->execute($plan['date'], $mode, $keep);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $d = $result['done'];
        $this->info(sprintf('Done: %d records deleted, %d put back, %d changed back, %d swipes and other rows deleted, %d audit entries removed. The next run starts on %s.',
            $d['deleted'], $d['restored'], $d['reverted'], $d['rows'], $d['audits'], $plan['date']));

        return self::SUCCESS;
    }
}
