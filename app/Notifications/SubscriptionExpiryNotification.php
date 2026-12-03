<?php

namespace App\Notifications;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SubscriptionExpiryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Subscription $subscription,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return filled($notifiable->routeNotificationFor('mail'))
            ? ['database', 'mail']
            : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $isTrial = $this->subscription->status === SubscriptionStatus::Trial;

        return [
            'type' => 'subscription_expiring',
            'tenant_id' => $this->subscription->tenant_id,
            'subscription_id' => $this->subscription->getKey(),
            'plan' => $this->subscription->plan?->name,
            'ends_at' => $this->subscription->end_at?->toIso8601String(),
            'title' => [
                'en' => $isTrial ? 'Your free trial ends soon' : 'Subscription expiring soon',
                'ar' => $isTrial ? 'فترتك التجريبية المجانية ستنتهي قريبًا' : 'الاشتراك سينتهي قريبًا',
            ],
            'message' => [
                'en' => $isTrial
                    ? 'Your BookResa free trial will end within the next 24 hours. Choose a plan to keep using your workspace.'
                    : 'Your BookResa subscription will expire within the next 24 hours.',
                'ar' => $isTrial
                    ? 'ستنتهي تجربتك المجانية في BookResa خلال الـ24 ساعة القادمة. اختر خطة لمواصلة استخدام مساحة العمل.'
                    : 'اشتراك BookResa الخاص بك سينتهي خلال الـ24 ساعة القادمة.',
            ],
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isTrial = $this->subscription->status === SubscriptionStatus::Trial;
        $message = $isTrial
            ? 'Your BookResa free trial will end within the next 24 hours. Choose a plan to keep using your workspace.'
            : 'Your subscription will expire within the next 24 hours.';
        $subject = $isTrial ? 'Your free trial ends soon' : 'Subscription expiring soon';

        return (new MailMessage)
            ->subject($subject)
            ->greeting('BookResa')
            ->line($message)
            ->line('Plan: '.(data_get($this->subscription->plan, 'name.en') ?? data_get($this->subscription->plan, 'name') ?? 'Plan'))
            ->line('Ends: '.$this->subscription->end_at?->format('Y-m-d H:i').' UTC');
    }
}
