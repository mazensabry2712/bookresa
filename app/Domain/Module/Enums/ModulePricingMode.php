<?php

namespace App\Domain\Module\Enums;

enum ModulePricingMode: string
{
    case IncludedOnly = 'included_only';
    case Free = 'free';
    case Paid = 'paid';
    case AdminOnly = 'admin_only';
}
