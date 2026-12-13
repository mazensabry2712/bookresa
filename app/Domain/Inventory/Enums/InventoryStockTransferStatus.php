<?php

namespace App\\Domain\\Inventory\\Enums;

enum InventoryStockTransferStatus: string
{
    case Draft = 'draft';
    case Dispatched = 'dispatched';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function canReceive(): bool
    {
        return in_array($this, [self::Dispatched, self::PartiallyReceived], true);
    }

    public function isInTransit(): bool
    {
        return $this->canReceive();
    }
}
