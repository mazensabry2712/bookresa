<?php

namespace App\Domain\Booking\Models;

use App\Domain\Tenant\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Durable per-channel delivery record for booking notifications.
 *
 * @property int $tenant_id
 * @property int $booking_id
 * @property string $kind
 * @property string $channel
 * @property string $delivery_key
 * @property string $status
 * @property int $attempts
 * @property \Carbon\CarbonImmutable $starts_at
 * @property \Carbon\CarbonImmutable $available_at
 * @property \Carbon\CarbonImmutable|null $dispatched_at
 * @property \Carbon\CarbonImmutable|null $claimed_at
 * @property \Carbon\CarbonImmutable|null $sent_at
 * @property string|null $dispatch_token
 * @property string|null $last_error
 */
final class BookingNotificationDelivery extends Model
{
    protected $fillable = [
        'tenant_id',
        'booking_id',
        'kind',
        'channel',
        'delivery_key',
        'status',
        'attempts',
        'starts_at',
        'available_at',
        'dispatched_at',
        'claimed_at',
        'sent_at',
        'dispatch_token',
        'last_error',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'starts_at' => 'immutable_datetime',
            'available_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
