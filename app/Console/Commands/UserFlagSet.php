<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserFlag;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('userflag:set {--email= : Set flag for specific user by email address (if omitted, flag will apply to all users)} {flag}')]
#[Description('Sets a user flag for one or all users')]
class UserFlagSet extends Command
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

        // ensure user flag is defined in kos config
        if (array_key_exists($this->argument('flag'), config('kwartzlabos.user_flags'))) {
            if ($this->option('email')) {                   // specific user
                // lookup email address
                $user = User::where('email', $this->option('email'))->first();
                if ($user != null) {

                    // skip if flag already exists
                    if ($user->flags->contains('flag', $this->argument('flag'))) {
                        $this->info('Setting flag *'.$this->argument('flag').'* for '.$user->get_name().' - already exists, skipping');
                    } else {
                        $this->info('Setting flag *'.$this->argument('flag').'* for '.$user->get_name());
                        $flag = new UserFlag(['flag' => $this->argument('flag')]);
                        $user->flags()->save($flag);
                    }
                } else {
                    $this->error('No user found with email address '.$this->option('email'));

                    return self::FAILURE;
                }
            } else {                                        // all users

                if ($this->confirm('WARNING: You are about to set the user flag *'.$this->argument('flag').'* for ALL kOS users and will take effect immediately. Do you wish to continue?')) {
                    $this->info('Setting flag *'.$this->argument('flag').'* for all users...');

                    // get all users
                    $users = User::orderby('first_name')->orderby('last_name')->get();
                    foreach ($users as $user) {
                        // skip if flag already exists
                        if ($user->flags->contains('flag', $this->argument('flag'))) {
                            $this->info('Setting flag *'.$this->argument('flag').'* for '.$user->get_name().' - already exists, skipping');
                        } else {
                            $this->info('Setting flag *'.$this->argument('flag').'* for '.$user->get_name());
                            $flag = new UserFlag(['flag' => $this->argument('flag')]);
                            $user->flags()->save($flag);
                        }
                    }
                }
            }
        } else {
            $this->error('Unknown user flag: '.$this->argument('flag'));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
