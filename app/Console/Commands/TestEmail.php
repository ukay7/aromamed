<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one short email, to check the email settings in .env. Codes for client accounts go out the same
 * way, so when this one arrives, they will too.
 */
class TestEmail extends Command
{
    protected $signature = 'clinic:test-email {to : The address the test email goes to}';

    protected $description = 'Send a short test email, to check the email settings in .env before clients rely on their codes';

    public function handle(): int
    {
        $to = trim((string) $this->argument('to'));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('"'.$to.'" is not an email address.');

            return self::FAILURE;
        }
        $service = (string) config('mail.default');
        $sender = (string) config('mail.from.name');
        $this->line('Email service: '.$service);
        $this->line('Sent from: '.$sender.' <'.config('mail.from.address').'>');
        if ($service === 'log') {
            $this->warn('No email service is set (MAIL_MAILER=log), so nothing is sent. Until one is set, the clinic stands in for the codes of client accounts.');

            return self::FAILURE;
        }
        try {
            Mail::raw('This is a test from '.$sender.'. Codes for client accounts come from this address.', fn ($message) => $message->to($to)->subject('Test email · '.$sender));
        } catch (Throwable $problem) {
            $this->error('The email could not be sent: '.$problem->getMessage());

            return self::FAILURE;
        }
        $this->info('Sent to '.$to.'. Look in the inbox, and in spam.');
        $this->line('Codes for client accounts: '.(config('clinic.email_codes') ? 'sent by email.' : 'still handled by the clinic, because CLINIC_EMAIL_CODES is false.'));

        return self::SUCCESS;
    }
}
