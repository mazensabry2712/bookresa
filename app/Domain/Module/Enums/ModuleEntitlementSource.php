<?php

namespace App\Domain\Module\Enums;

enum ModuleEntitlementSource: string
{
    case FreeCatalog = 'free_catalog';
    case AdminGrant = 'admin_grant';
    case PaidAddon = 'paid_addon';
    case TrialAddon = 'trial_addon';
    case BaseSubscription = 'base_subscription';
}
