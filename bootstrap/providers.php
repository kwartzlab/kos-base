<?php

use App\Providers\AppServiceProvider;
use App\Providers\ComposerServiceProvider;
use Laravel\Tinker\TinkerServiceProvider;
use OwenIt\Auditing\AuditingServiceProvider;
use Spatie\GoogleCalendar\GoogleCalendarServiceProvider;

return [
    AppServiceProvider::class,
    ComposerServiceProvider::class,
    TinkerServiceProvider::class,
    AuditingServiceProvider::class,
    GoogleCalendarServiceProvider::class,
];
