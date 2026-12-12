<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Enums\InventoryMovementType;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordInventoryStockMovement
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function handle(InventoryProduct $product, array $data, ?int $actorId): InventoryStockMovement
    {
        $tenantId = $this->currentTenant->idOrFail();
        $type = InventoryMovementType::from((string) $data['type']);

        $payload = [
            'product_id' => (int) $product->getKey(),
            'type' => $type->value,
            'quantity' => $data['quantity'] ?? null,
            'counted_quantity' => $data['counted_quantity'] ?? null,
            'external_reference' => $data['external_reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        // Keep the historical fingerprint unchanged for every existing/manual movement.
        // Purchase-order receipts opt in to a fixed cost snapshot and include it in their fingerprint.
        if (array_key_exists('unit_cost_minor', $data) || array_key_exists('currency', $data)) {
            $payload['unit_cost_minor'] = $data['unit_cost_minor'] ?? null;
            $payload['currency'] = $data['currency'] ?? null;
        }

        $payloadHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return DB::transaction(function () use ($product, $data, $actorId, $tenantId, $type, $payloadHash): InventoryStockMovement {
            $locked = InventoryProduct::query()
                ->whereKey($product->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $key = (string) $data['idempotency_key'];
            $existing = InventoryStockMovement::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                if (
                    (int) $existing->product_id !== (int) $locked->getKey()
                    || ! hash_equals($existing->payload_hash, $payloadHash)
                ) {
                    throw ValidationException::withMessages([
                        'movement' => 'This movement request was already used with different details. Refresh before recording another movement.',
                    ]);
                }

                return $existing;
            }

            if (! $locked->is_active) {
                throw ValidationException::withMessages([
                    'product' => 'Inactive products cannot receive stock movements.',
                ]);
            }

            $before = $this->toMilliunits((string) $locked->stock_on_hand);
            $delta = match ($type) {
                InventoryMovementType::Receipt => $this->toMilliunits((string) $data['quantity']),
                InventoryMovementType::Issue => -$this->toMilliunits((string) $data['quantity']),
                InventoryMovementType::Adjustment => $this->toMilliunits((string) $data['counted_quantity']) - $before,
            };

            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'counted_quantity' => 'The counted quantity matches the current balance. No adjustment is required.',
                ]);
            }

            $after = $before + $delta;
            if ($after < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'The requested issue exceeds the available stock.',
                ]);
            }

            $movementCost = $locked->cost_minor;
            $movementCurrency = $locked->currency;

            if (array_key_exists('unit_cost_minor', $data)) {
                $rawCost = (string) $data['unit_cost_minor'];
                if (! preg_match('/^\d{1,18}$/', $rawCost)) {
                    throw ValidationException::withMessages([
                        'movement' => 'The movement cost snapshot is invalid.',
                    ]);
                }

                $movementCost = (int) $rawCost;
            }

            if (array_key_exists('currency', $data)) {
                $movementCurrency = strtoupper((string) $data['currency']);
            }

            if (
                ! preg_match('/^[A-Z]{3}$/', $movementCurrency)
                || $movementCurrency !== $locked->currency
            ) {
                throw ValidationException::withMessages([
                    'movement' => 'The movement cost currency must match the product currency.',
                ]);
            }

            $now = now();
            $locked->forceFill([
                'stock_on_hand' => $this->fromMilliunits($after),
            ])->save();

            return InventoryStockMovement::query()->create([
                'tenant_id' => $tenantId,
                'product_id' => $locked->getKey(),
                'recorded_by' => $actorId,
                'reference' => 'INV-'.$now->format('ymdHis').'-'.Str::upper(Str::random(6)),
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'movement_type' => $type,
                'quantity_delta' => $this->fromMilliunits($delta),
                'quantity_before' => $this->fromMilliunits($before),
                'quantity_after' => $this->fromMilliunits($after),
                'product_name_snapshot' => $locked->name,
                'sku_snapshot' => $locked->sku,
                'unit_cost_minor' => $movementCost,
                'currency' => $movementCurrency,
                'external_reference' => $data['external_reference'] ?: null,
                'notes' => $data['notes'] ?: null,
                'recorded_at' => $now,
            ]);
        }, attempts: 3);
    }

    private function toMilliunits(string $value): int
    {
        if (! preg_match('/^(\d{1,11})(?:\.(\d{1,3}))?$/', $value, $matches)) {
            throw ValidationException::withMessages([
                'quantity' => 'Enter a non-negative quantity with up to three decimal places.',
            ]);
        }

        return ((int) $matches[1] * 1000) + (int) str_pad($matches[2] ?? '', 3, '0');
    }

    private function fromMilliunits(int $value): string
    {
        $absolute = abs($value);

        return ($value < 0 ? '-' : '')
            .intdiv($absolute, 1000).'.'.str_pad((string) ($absolute % 1000), 3, '0', STR_PAD_LEFT);
    }
}
