<?php

namespace App\Console\Commands;

use App\Support\SyntheticDataCheck;
use Illuminate\Console\Command;

/**
 * Looks for synthetic (made-up) development data in this database and prints how much of each mark
 * it finds: counts only, never names or email addresses. Read-only, and runs in every environment,
 * production included (deploy.sh runs it after every deploy). Exits with 1 if it finds anything or
 * cannot read the database, so scripts can tell.
 */
class SyntheticDataCheckCommand extends Command
{
    protected $signature = 'synthetic:check';

    protected $description = 'Look for synthetic development data in this database (read-only; prints counts only)';

    public function handle(SyntheticDataCheck $check): int
    {
        $result = $check->run('the synthetic:check command');

        if ($result['error'] !== null) {
            $this->error('Synthetic data check: '.$result['error']);

            return self::FAILURE;
        }
        $found = SyntheticDataCheck::found($result);
        if ($found === []) {
            $this->info('Synthetic data check: none found.');

            return self::SUCCESS;
        }

        $this->error('WARNING: this database holds synthetic (made-up) development data.');
        foreach ($found as $label => $count) {
            $this->line("  - $label: $count");
        }
        $this->line('Tell the kOS developers. Do not remove anything until they know how it got here.');

        return self::FAILURE;
    }
}
