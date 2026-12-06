<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PlayerPasswordlessOtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $otpCode,
        private readonly string $mailer,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->mailer($this->mailer)
            ->subject('Your TsadaBet verification code')
            ->line('Use this code to continue:')
            ->line("**{$this->otpCode}**")
            ->line('The code expires in 5 minutes.')
            ->line('If you did not request this code, you can ignore this email.');
    }

    public function otpCodeForTesting(): string
    {
        return $this->otpCode;
    }
}
