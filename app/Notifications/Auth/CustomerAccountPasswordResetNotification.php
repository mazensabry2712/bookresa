<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CustomerAccountPasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('customer.portal.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);

        return (new MailMessage)
            ->subject(__('customer_portal.password_reset_subject'))
            ->greeting(__('customer_portal.password_reset_greeting', ['name' => $notifiable->name]))
            ->line(__('customer_portal.password_reset_intro'))
            ->action(__('customer_portal.password_reset_action'), $url)
            ->line(__('customer_portal.password_reset_expiry'))
            ->line(__('customer_portal.password_reset_ignore'));
    }
}
