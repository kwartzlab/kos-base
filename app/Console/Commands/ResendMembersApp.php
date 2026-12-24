<?php

namespace App\Console\Commands;

use App\Mail\MemberApp;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('email:memberapp {--email= : Member email address (will re-send latest application) } {--recipient= : Recipient address to send emails (overrides pre-configured options)}')]
#[Description('Resends a membership application')]
class ResendMembersApp extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($this->option('email')) {

            // retrieve user account
            $user = User::where('email', $this->option('email'))->first();

            if ($user == null) {
                $this->error('No member found with that email address.');

                return self::FAILURE;
            }

            if ($this->option('recipient')) {
                $recipient = $this->option('recipient');
            } else {
                $recipient = null;
            }

            // retrieve latest membership application for this email address
            $form = $user->memberapp()->latest()->first();
            if ($form === null) {
                $this->error('No membership application found for '.$user->get_name().'.');

                return self::FAILURE;
            }

            $responses = json_decode($form->data, true);

            // build array for email use
            $email_data = [
                'name' => $user->get_name(),
                'photo' => \URL::to('/storage/images/users/'.$user->photo.'.jpeg'),
                'skip_fields' => ['first_name', 'last_name', 'first_preferred', 'last_preferred', 'email', 'phone', 'address', 'city', 'province', 'postal', 'photo', 'pronouns'],
                'recipient' => $recipient,
                'form_data' => $responses,
            ];

            foreach (['members', 'admin'] as $destination) {
                if (! MemberApp::canBeSent($destination, $recipient)) {
                    $this->error("No address is configured for the $destination copy; nothing was sent.");

                    return self::FAILURE;
                }
            }

            // send email to members (limited contact info)
            \Mail::send(new MemberApp($email_data, 'members'));

            // send email to admins (full contact info)
            \Mail::send(new MemberApp($email_data, 'admin'));

            $this->info('Membership Application emails for '.$user->get_name().' sent.');

        } else {
            $this->error('No member email address specified.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
