<?php

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Redis;

return [

    // Set here, not with APP_NAME in .env: emails print this name, and the framework would fall back to
    // "Laravel". APP_NAME also names the session cookie, so adding it to .env signs members out.
    'name' => 'KwartzlabOS',

    'timezone' => 'America/Toronto',

    'deploy_secret' => env('APP_DEPLOY_SECRET'),

    // kOS answers only to the host name in APP_URL. Other names it must answer to, such as the
    // server's address on the lab network if a door or tool device uses it, go in TRUSTED_HOSTS,
    // separated by commas (exact names, no wildcards).
    'trusted_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_HOSTS', ''))))),

    'aliases' => Facade::defaultAliases()->merge([
        'Redis' => Redis::class,
    ])->toArray(),

];
