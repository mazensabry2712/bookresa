<?php

namespace App\Domain\Billing\Enums;

enum WorkspaceBaseSubscriptionStatus: string
{
    case Unconfigured = 'unconfigured';
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Complimentary = 'complimentary';
    case Cancelled = 'cancelled';
}
