<?php

namespace App\Domain\Module\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only evidence for a successful global module pricing publication.
 *
 * @property int $version_id
 * @property int|null $previous_published_version_id
 * @property int|null $actor_user_id
 * @property string $event_type
 * @property string $approved_candidate_checksum
 * @property string $published_snapshot_checksum
 * @property string $source_checksum
 * @property CarbonImmutable $occurred_at
 */
class GlobalModulePricingPublicationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'version_id',
        'previous_published_version_id',
        'actor_user_id',
        'event_type',
        'approved_candidate_checksum',
        'published_snapshot_checksum',
        'source_checksum',
        'reason',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'version_id' => 'integer',
            'previous_published_version_id' => 'integer',
            'actor_user_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Global module pricing publication events are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Global module pricing publication events cannot be deleted.');
        });
    }

    /** @return BelongsTo<GlobalModulePricingVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(GlobalModulePricingVersion::class, 'version_id');
    }

    /** @return BelongsTo<GlobalModulePricingVersion, $this> */
    public function previousPublishedVersion(): BelongsTo
    {
        return $this->belongsTo(GlobalModulePricingVersion::class, 'previous_published_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
