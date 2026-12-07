<?php

namespace App\Domain\Billing\Enums;

enum WorkspaceFeatureSelectionStatus: string
{
    case PendingInvoice = 'pending_invoice';
    case Active = 'active';
    case PastDue = 'past_due';
    case CancelAtPeriodEnd = 'cancel_at_period_end';
    case Cancelled = 'cancelled';
}
