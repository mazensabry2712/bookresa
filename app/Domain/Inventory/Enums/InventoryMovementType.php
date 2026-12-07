<?php
namespace App\Domain\Inventory\Enums;
enum InventoryMovementType: string { case Receipt='receipt'; case Issue='issue'; case Adjustment='adjustment'; }
