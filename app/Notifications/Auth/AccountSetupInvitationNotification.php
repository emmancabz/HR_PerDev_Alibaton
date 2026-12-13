<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountSetupInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $accountEmail,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $this->accountEmail,
        ]);

        $expires = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage())
            ->subject('Set up your Alibaton account')
            ->greeting('Welcome to Alibaton')
            ->line('An account has been created for you in the Performance & Development system.')
            ->line('Use the secure link below to set your password.')
            ->action('Set Up Account', $url)
            ->line("This invitation expires in {$expires} minutes.")
            ->line('If you were not expecting this invitation, contact your system administrator.');
    }
}
