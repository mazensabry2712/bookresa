<?php

namespace App\Domain\Business\Enums;

enum CommercialCatalogVersionStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Published = 'published';
    case Superseded = 'superseded';
    case Rejected = 'rejected';
}
