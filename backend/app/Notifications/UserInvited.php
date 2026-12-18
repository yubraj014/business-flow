<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $businessName, public string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You're invited to {$this->businessName} on Business Flow")
            ->greeting('Kia ora!')
            ->line("You've been given a login for {$this->businessName}.")
            ->action('Set your password', $this->url)
            ->line('This link expires in '.config('access.invitation_hours').' hours. If you were not expecting it, you can ignore this email.');
    }
}
