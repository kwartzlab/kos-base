<?php

namespace App\Console\Commands;

use App\Support\AuditRedacted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Removes password hashes from audit entries written before the audit log redacted them
 * (App\Support\AuditRedacted). Each hash becomes the [redacted] marker; nothing else in the entry
 * changes. Without --force it only counts. It prints counts only, never member data.
 *
 * A one-off for production, run once the Board has agreed: it edits the audit history.
 */
class AuditRedactPasswords extends Command
{
    protected $signature = 'audit:redact-passwords
        {--force : Redact them (without it, only count)}';

    protected $description = 'Replace password hashes in older audit entries with [redacted] (counts only without --force)';

    public function handle(): int
    {
        $found = ['entries' => 0, 'hashes' => 0];
        $changes = [];
        // Any audit entry whose old or new values hold a password, whatever model type it names.
        DB::table('audits')
            ->where(fn ($q) => $q->where('old_values', 'like', '%"password"%')->orWhere('new_values', 'like', '%"password"%'))
            ->orderBy('id')
            ->chunkById(500, function ($entries) use (&$found, &$changes) {
                foreach ($entries as $entry) {
                    $update = [];
                    foreach (['old_values', 'new_values'] as $column) {
                        $values = json_decode((string) $entry->$column, true);
                        if (is_array($values) && array_key_exists('password', $values) && $values['password'] !== AuditRedacted::MARKER) {
                            $values['password'] = AuditRedacted::MARKER;
                            $update[$column] = json_encode($values);
                            $found['hashes']++;
                        }
                    }
                    if ($update) {
                        $found['entries']++;
                        $changes[$entry->id] = $update;
                    }
                }
            });

        if ($found['entries'] === 0) {
            $this->info('No audit entries hold a password hash.');

            return self::SUCCESS;
        }
        $this->line("{$found['entries']} audit entries hold {$found['hashes']} password hashes.");
        if (! $this->option('force')) {
            $this->line('Nothing was changed. Run again with --force to replace them with '.AuditRedacted::MARKER.'.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($changes) {
            foreach ($changes as $id => $update) {
                DB::table('audits')->where('id', $id)->update($update);
            }
        });
        Log::warning("audit:redact-passwords replaced {$found['hashes']} password hashes in {$found['entries']} audit entries with ".AuditRedacted::MARKER.'.');
        $this->info("Done: {$found['hashes']} password hashes in {$found['entries']} audit entries are now ".AuditRedacted::MARKER.'.');

        return self::SUCCESS;
    }
}
