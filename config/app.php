<?php

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Redis;

return [

    // Set here, not with APP_NAME in .env: emails print this name, and the framework would fall back to
    // "Laravel". APP_NAME also names the session cookie, so adding it to .env signs members out.
    'name' => 'KwartzlabOS',

    'timezone' => 'America/Toronto',

    'deploy_secret' => env('APP_DEPLOY_SECRET'),

    'aliases' => Facade::defaultAliases()->merge([
        'Redis' => Redis::class,
    ])->toArray(),

];
