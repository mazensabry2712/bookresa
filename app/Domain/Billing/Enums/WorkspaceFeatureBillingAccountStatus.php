<?php

namespace App\Domain\Billing\Enums;

enum WorkspaceFeatureBillingAccountStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Closed = 'closed';
}
