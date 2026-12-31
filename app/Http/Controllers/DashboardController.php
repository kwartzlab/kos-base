<?php

namespace App\Http\Controllers;

use App\Charts\LabActivityChart;
use App\Models\Gatekeeper;
use App\Models\User;
use Carbon\Carbon;
use Spatie\GoogleCalendar\Event;

class DashboardController extends Controller
{
    public function index()
    {
        // compile latest new members
        $latest_members = User::where(['status' => 'active'])->orderby('date_admitted', 'desc')->orderby('first_preferred')->limit(5)->get();

        // compile latest applicants
        $latest_applicants = User::where(['status' => 'applicant'])->orderby('date_applied', 'desc')->orderby('first_preferred')->limit(5)->get();

        // get active gatekeepers that user is authorized for
        $gatekeepers = Gatekeeper::where(['status' => 'enabled', 'type' => 'lockout'])->orderby('name')->get();

        /* EVENTS CALENDAR */
        $events = collect();
        if (config('app.env') === 'production') {
            try {
                $events = app(Event::class)::get(Carbon::now(), Carbon::now()->addDay(14));
            } catch (\Throwable $e) {
                // the calendar is only one part of the home page, so the page opens without it
                report($e);
            }
        }

        $events = $events->groupby((function ($val) {
            if ($val->start->date == null) {
                return Carbon::parse($val->startDateTime)->format('Y-m-d');
            } else {
                return Carbon::parse($val->startDate)->format('Y-m-d');
            }
        }));
        $events = $events->slice(0, 9);

        $lab_activity_chart = new LabActivityChart;

        return view('dashboard.index', compact(
            'latest_members',
            'latest_applicants',
            'gatekeepers',
            'events',
            'lab_activity_chart'
        ));
    }
}
