<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;

class VerifyEmailWithMailer extends VerifyEmail
{
    public function __construct(private readonly string $mailer)
    {
    }

    public function toMail($notifiable)
    {
        return parent::toMail($notifiable)->mailer($this->mailer);
    }
}
