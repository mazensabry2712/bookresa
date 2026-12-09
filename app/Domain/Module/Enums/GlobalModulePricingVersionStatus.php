<?php

namespace App\Domain\Module\Enums;

enum GlobalModulePricingVersionStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Published = 'published';
    case Superseded = 'superseded';
    case Rejected = 'rejected';
}
