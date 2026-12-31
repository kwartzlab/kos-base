<?php

namespace App\Support;

use App\DevSeed\DbWriter;
use App\DevSeed\SyntheticDataGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Looks for synthetic (made-up) development data in this database: the marks the data synthesizer
 * and the old development seed (db:seed) leave behind. Meant for production, where there should be
 * none; read-only, so unlike the synthesizer itself it runs everywhere. It reports counts only,
 * never names, email addresses or ids, so the result is safe to show on /devinfo.
 *
 * Run by the synthetic:check command (deploy.sh runs it after every deploy) and the Check now
 * button on /devinfo. The last result is kept in storage/app/synthetic-data-check.json.
 */
final class SyntheticDataCheck
{
    // The fixed accounts the old development seed (database/seeders/UsersTableSeeder.php) made.
    // Its other accounts are at @example.com, which is checked on its own.
    public const OLD_SEED_EMAILS = [
        'superuser-dev@kwartzlab.ca',
        'bod-dev@kwartzlab.ca',
        'kfa-dev@kwartzlab.ca',
        'bookkeeper-dev@kwartzlab.ca',
    ];

    private const RESULT = 'synthetic-data-check.json';

    private string $storage;

    // $storage: the storage/app folder (tests give their own).
    public function __construct(?string $storage = null)
    {
        $this->storage = $storage ?? storage_path('app');
    }

    /**
     * How many of each mark this database holds (label => count). Throws if the database cannot
     * be read.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        return [
            'Audit entries made by the synthesizer (tagged '.SyntheticDataGuard::BASE_TAG.' or '.DbWriter::TAG.')' => DB::table('audits')->where('tags', 'like', '%devseed:%')->count(),
            'Door and tool swipes made by the synthesizer' => DB::table('authentications')->where('meta_data', 'like', '%"synthetic":"devseed:%')->count(),
            'Accounts with an @example.com email address' => DB::table('users')->where('email', 'like', '%@example.com')->count(),
            'Accounts with the synthesizer\'s development password' => DB::table('users')->whereIn('password', DbWriter::PASSWORD_HASHES)->count(),
            'Accounts from the old development seed (db:seed)' => DB::table('users')->whereIn('email', self::OLD_SEED_EMAILS)->count(),
            'The synthesizer\'s marker file (storage/app/'.DbWriter::MARKER.')' => is_file($this->storage.'/'.DbWriter::MARKER) ? 1 : 0,
        ];
    }

    /**
     * Checks now and keeps the result as the last one. $from says what ran it, for the record.
     *
     * @return array{checked_at: string, from: string, counts: array<string, int>, error: ?string}
     */
    public function run(string $from): array
    {
        try {
            $counts = $this->counts();
            $error = null;
        } catch (Throwable $e) {
            // Not the exception's message: it can hold server details, and the page shows this.
            $counts = [];
            $error = 'The database could not be checked.';
        }
        $result = ['checked_at' => now()->utc()->toIso8601String(), 'from' => $from, 'counts' => $counts, 'error' => $error];
        File::ensureDirectoryExists($this->storage);
        file_put_contents($this->storage.'/'.self::RESULT, json_encode($result, JSON_PRETTY_PRINT));

        return $result;
    }

    /** The last result kept, or null if this server was never checked. */
    public function last(): ?array
    {
        $file = $this->storage.'/'.self::RESULT;
        if (! is_file($file)) {
            return null;
        }
        $result = json_decode((string) file_get_contents($file), true);

        return is_array($result) && isset($result['checked_at']) ? $result : null;
    }

    /** The marks a result found (label => count, only those above zero). */
    public static function found(array $result): array
    {
        return array_filter($result['counts'] ?? [], fn ($n) => $n > 0);
    }
}
