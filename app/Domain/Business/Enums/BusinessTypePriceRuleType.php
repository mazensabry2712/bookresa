<?php

namespace App\Domain\Business\Enums;

enum BusinessTypePriceRuleType: string
{
    case FixedFinalPrice = 'fixed_final_price';
    case FixedDiscount = 'fixed_discount';
    case PercentageDiscount = 'percentage_discount';
}
