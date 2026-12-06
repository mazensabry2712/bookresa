<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PublicContactMessageNotification extends Notification
{
    /** @param array{name:string,email:string,phone?:string,subject:string,message:string} $contact */
    public function __construct(private readonly array $contact)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('public.contact.mail_subject'))
            ->greeting(__('public.contact.mail_greeting'))
            ->replyTo($this->contact['email'], $this->contact['name'])
            ->line(__('public.contact.mail_name', ['name' => $this->contact['name']]))
            ->line(__('public.contact.mail_email', ['email' => $this->contact['email']]))
            ->line(__('public.contact.mail_phone', ['phone' => $this->contact['phone'] ?? '—']))
            ->line(__('public.contact.mail_topic', ['subject' => $this->contact['subject']]))
            ->line(__('public.contact.mail_message'))
            ->line($this->contact['message']);
    }
}
