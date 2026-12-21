<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class StaffInvitation extends ResetPassword
{
    protected function buildMailMessage($url)
    {
        return (new MailMessage)
            ->subject('Set up your DMEAS staff account')
            ->greeting('Welcome to DMEAS')
            ->line('An administrator has invited you to use DMEAS.')
            ->action('Set your password', $url)
            ->line('This link expires in ' .
                config('auth.passwords.users.expire') .
                ' minutes.')
            ->line('If you were not expecting this invitation, ignore this email.');
    }
}