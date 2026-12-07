<?php

use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Redis;

return [

    'timezone' => 'America/Toronto',

    'deploy_secret' => env('APP_DEPLOY_SECRET'),

    'aliases' => Facade::defaultAliases()->merge([
        'Redis' => Redis::class,
    ])->toArray(),

];
