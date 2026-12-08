<?php

namespace App\Domain\Business\Enums;

enum BusinessTypeModuleAvailability: string
{
    case Included = 'included';
    case OptionalPaid = 'optional_paid';
    case OptionalFree = 'optional_free';
    case AdminOnly = 'admin_only';
    case Unavailable = 'unavailable';
}
