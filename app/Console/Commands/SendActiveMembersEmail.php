<?php

namespace App\Console\Commands;

use App\Mail\RecentMembers;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('generate:recentmembersemail')]
#[Description('Generates an emailed report of active members with 3 or more key events in the past month')]
class SendActiveMembersEmail extends Command
{
    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! RecentMembers::canBeSent()) {
            $this->error('No recipient is configured (kwartzlabos.membership_app.admin.to); nothing was sent.');

            return self::FAILURE;
        }

        $this->info('Generating list of active members...');

        // get all active users
        $users = User::where('status', 'active')->orderby('first_preferred')->orderby('last_preferred')->get();

        // find authentications from the past month, if more than 3 add them to the list
        $email_data['member_list'] = User::where('status', 'active')
            ->whereHas('authentications', function ($query) {
                $query->whereRelation('gatekeeper', 'type', 'doorway')
                    ->where('lock_in', '>=', Carbon::now()->subMonth()->toDateTimeString());
            }, '>', 3)
            ->orderby('first_preferred')
            ->orderby('last_preferred')
            ->get()
            ->map(function ($member) {
                return $member->get_name();
            });

        $date = Carbon::now();
        $email_data['month_reported'] = $date->subMonth()->format('F Y');

        // send email
        \Mail::send(new RecentMembers($email_data));

        $this->info('Email sent.');

        return self::SUCCESS;
    }
}
