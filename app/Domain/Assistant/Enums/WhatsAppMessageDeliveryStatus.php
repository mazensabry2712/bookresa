<?php

namespace App\Domain\Assistant\Enums;

enum WhatsAppMessageDeliveryStatus: string
{
    case Pending = 'pending';
    case Attempted = 'attempted';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case BlockedWindow = 'blocked_window';
    case BlockedFreeTier = 'blocked_free_tier';
}
