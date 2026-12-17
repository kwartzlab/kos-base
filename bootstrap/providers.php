<?php

use App\Providers\AppServiceProvider;
use App\Providers\ComposerServiceProvider;
use App\Providers\RouteServiceProvider;
use Laravel\Tinker\TinkerServiceProvider;
use OwenIt\Auditing\AuditingServiceProvider;
use Spatie\GoogleCalendar\GoogleCalendarServiceProvider;

return [
    AppServiceProvider::class,
    ComposerServiceProvider::class,
    RouteServiceProvider::class,
    TinkerServiceProvider::class,
    AuditingServiceProvider::class,
    GoogleCalendarServiceProvider::class,
];
