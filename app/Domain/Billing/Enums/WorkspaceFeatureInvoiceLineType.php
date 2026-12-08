<?php

namespace App\Domain\Billing\Enums;

enum WorkspaceFeatureInvoiceLineType: string
{
    case IndustryBase = 'industry_base';
    case ModuleAddon = 'module_addon';
}
