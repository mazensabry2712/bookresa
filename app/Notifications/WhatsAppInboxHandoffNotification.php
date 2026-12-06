<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class WhatsAppInboxHandoffNotification extends Notification
{
    public function __construct(
        private readonly int $tenantId,
        private readonly int $conversationId,
        private readonly string $customerNumber,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'whatsapp_handoff',
            'tenant_id' => $this->tenantId,
            'conversation_id' => $this->conversationId,
            'customer_number' => $this->customerNumber,
            'title' => [
                'en' => 'A WhatsApp conversation needs your team',
                'ar' => 'محادثة واتساب تحتاج إلى متابعة الفريق',
            ],
            'message' => [
                'en' => 'A customer asked to speak with a team member. Open the conversation to take ownership and reply.',
                'ar' => 'طلب العميل التحدث إلى أحد أعضاء الفريق. افتح المحادثة لاستلامها والرد عليه.',
            ],
        ];
    }
}
