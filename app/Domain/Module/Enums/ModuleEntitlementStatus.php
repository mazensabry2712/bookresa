<?php

namespace App\Domain\Module\Enums;

enum ModuleEntitlementStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
