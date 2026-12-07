<?php

namespace App\DevSeed;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Decides whether the synthetic data tools (generate and roll back) may touch this database.
 * They must never run against production, so several independent checks each refuse on their
 * own, and every entry point asks: the routes, the menu, the pages, the commands, and the
 * database writer and rollback just before their first write. Settings: config/synthetic.php.
 *
 * Environment checks (no database needed): the environment allowlist, the explicit opt-in, and
 * the production web, server and database names. Database checks: the database must carry the
 * base seed's mark, and must not hold more than a handful of real-looking accounts.
 */
final class SyntheticDataGuard
{
    // The base seed tags its audit entries with this; production has none.
    public const BASE_TAG = 'devseed:base';

    /** Reasons the environment rules the tools out (empty: allowed). */
    public static function environmentProblems(): array
    {
        $problems = [];
        $env = (string) app()->environment();
        if (! in_array($env, (array) config('synthetic.allowed_environments'), true)) {
            $problems[] = "The environment is \"$env\"; the tools only run in: "
                .implode(', ', (array) config('synthetic.allowed_environments')).'.';
        }
        if (config('synthetic.enabled') !== true) {
            $problems[] = 'SYNTHETIC_DATA_TOOLS=true is not set in this server\'s .env.';
        }

        $productionHosts = array_map('strtolower', (array) config('synthetic.production_hosts'));
        $hosts = ['APP_URL' => strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))];
        if (app()->bound('request')) {
            // On the command line this is the framework's placeholder request (localhost).
            $hosts['the request'] = strtolower(request()->getHost());
        }
        foreach ($hosts as $where => $host) {
            if ($host !== '' && in_array($host, $productionHosts, true)) {
                $problems[] = "The host in $where is $host, a production address.";
            }
        }

        $server = strtolower((string) gethostname());
        $serverNames = array_map('strtolower', array_merge((array) config('synthetic.production_server_hostnames'), $productionHosts));
        if ($server !== '' && in_array($server, $serverNames, true)) {
            $problems[] = "This server is $server, a production server.";
        }

        $c = config('database.default');
        $name = strtolower((string) config("database.connections.$c.database"));
        $host = strtolower((string) config("database.connections.$c.host"));
        foreach (array_map('strtolower', (array) config('synthetic.production_databases')) as $db) {
            if ($db !== '' && ($db === $name || $db === "$host/$name")) {
                $problems[] = "The database is $db, a production database.";
            }
        }

        return $problems;
    }

    /** Reasons the database itself rules the tools out (empty: it looks synthetic). */
    public static function databaseProblems(): array
    {
        try {
            $problems = [];
            $marked = DB::table('audits')->where('tags', self::BASE_TAG)->exists()
                && str_ends_with(strtolower((string) DB::table('users')->where('id', 1)->value('email')), '@example.com');
            if (! $marked) {
                $problems[] = 'This database does not carry the base seed\'s mark (audits tagged '.self::BASE_TAG
                    .' and member 1 at @example.com). Load database/seeders/data/base-seed.sql into an empty database first.';
            }
            $real = DB::table('users')->whereNotNull('email')->where('email', 'not like', '%@example.com')->count();
            $max = (int) config('synthetic.max_real_users');
            if ($real > $max) {
                $problems[] = "This database has $real members with real-looking email addresses (the limit is $max), so it may hold real people's data.";
            }

            return $problems;
        } catch (Throwable $e) {
            return ['The database could not be checked: '.$e->getMessage()];
        }
    }

    /** Every reason the tools may not run here (empty: they may). */
    public static function problems(): array
    {
        $env = self::environmentProblems();

        // Without a safe environment the database is not even looked at.
        return $env ?: self::databaseProblems();
    }

    /** Whether the tools' routes and menu entries exist at all (environment checks only). */
    public static function environmentAllows(): bool
    {
        return self::environmentProblems() === [];
    }

    /** Stops the caller unless every check passes. */
    public static function assertSafe(): void
    {
        $problems = self::problems();
        if ($problems !== []) {
            throw new SyntheticDataRefused($problems);
        }
    }
}
