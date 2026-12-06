<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminRegistrationOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $otpCode,
        private readonly string $mailer,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->mailer($this->mailer)
            ->subject('Your admin verification code')
            ->line('Use the following verification code to complete your admin registration:')
            ->line("**{$this->otpCode}**")
            ->line('The code expires in 10 minutes.')
            ->line('If you did not request this, you can ignore this email.');
    }

    public function otpCodeForTesting(): string
    {
        return $this->otpCode;
    }
}
