<?php

namespace App\Domain\Inventory\Enums;

enum InventoryStockCountStatus: string
{
    case Counting = 'counting';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function canEdit(): bool
    {
        return $this === self::Counting;
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Posted, self::Cancelled], true);
    }
}
