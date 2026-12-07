<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * For tests of the synthetic data tools: loads the real base seed (database/seeders/data/
 * base-seed.sql) into the test database, opts in to the tools, and points storage and public
 * files at a throwaway folder so a test never touches a developer's marker file or photos.
 */
trait UsesSyntheticDatabase
{
    protected string $scratch;

    protected function useSyntheticDatabase(): void
    {
        $this->scratch = sys_get_temp_dir().'/kos-synthetic-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->scratch.'/storage/app');
        File::ensureDirectoryExists($this->scratch.'/public');
        $this->app->useStoragePath($this->scratch.'/storage');
        $this->app->usePublicPath($this->scratch.'/public');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->scratch));

        config(['synthetic.enabled' => true, 'app.url' => 'http://localhost']);
        self::loadBaseSeed();
    }

    // base-seed.sql is a MySQL dump: its strings use backslash escapes, which SQLite does not
    // know, so each string is unescaped and re-quoted the SQLite way before it runs.
    private static function loadBaseSeed(): void
    {
        // Split the raw dump first: in it, newlines inside strings are still escaped.
        $sql = file_get_contents(database_path('seeders/data/base-seed.sql'));
        foreach (explode(";\n", $sql) as $statement) {
            $statement = trim(preg_replace('/^--.*$/m', '', $statement));
            if (! str_starts_with($statement, 'INSERT')) {
                continue;
            }
            if (DB::getDriverName() === 'sqlite') {
                $statement = preg_replace_callback("/'((?:[^'\\\\]|\\\\.)*)'/s", function ($m) {
                    $text = preg_replace_callback('/\\\\(.)/s', fn ($e) => match ($e[1]) {
                        'n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1a", default => $e[1],
                    }, $m[1]);

                    return "'".str_replace("'", "''", $text)."'";
                }, $statement);
            }
            DB::unprepared($statement);
        }
    }
}
