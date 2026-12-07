<?php

namespace App\Domain\Billing\Enums;

enum WorkspaceFeatureInvoiceStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Paid = 'paid';
    case Refunded = 'refunded';
    case Void = 'void';
    case Uncollectible = 'uncollectible';
}
