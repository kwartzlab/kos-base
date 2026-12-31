<?php

/*
|--------------------------------------------------------------------------
| Synthetic data tools
|--------------------------------------------------------------------------
|
| The development tools that write made-up ("synthetic") data: the generator (devseed:generate
| and its page) and the rollback (devseed:rollback and its page). They must never run against
| production. App\DevSeed\SyntheticDataGuard checks every setting below, and every entry point
| (routes, menu, pages, commands, the database writer) asks it first.
|
*/

return [

    // Off unless this server's .env says SYNTHETIC_DATA_TOOLS=true. Production never sets it.
    // (true, 1, yes or on count as set; anything else, or nothing, as off)
    'enabled' => filter_var(env('SYNTHETIC_DATA_TOOLS', false), FILTER_VALIDATE_BOOLEAN),

    // The only environments (APP_ENV) the tools run in. An allowlist: anything else, including a
    // typo, refuses.
    'allowed_environments' => ['local', 'development', 'dev', 'testing'],

    // Production web addresses. The tools refuse if APP_URL or the request's host is one of them.
    'production_hosts' => ['kos.kwartzlab.ca'],

    // Production server names (as the hostname command prints them) and databases ('name' or
    // 'host/name'). To be filled in by the server owners; empty lists check nothing.
    'production_server_hostnames' => [],
    'production_databases' => [],

    // A synthetic database has made-up members only (all @example.com). A developer may add a few
    // real-looking accounts by hand; more than this many means real people's data, so refuse.
    'max_real_users' => 25,

];
