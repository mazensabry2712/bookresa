<?php

namespace App\Domain\Business\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only evidence for a successful industry catalog publication or baseline capture.
 *
 * @property int $business_type_id
 * @property int $version_id
 * @property int|null $previous_published_version_id
 * @property int|null $actor_user_id
 * @property string $event_type
 * @property string $approved_candidate_checksum
 * @property string $published_snapshot_checksum
 * @property string $source_checksum
 * @property CarbonImmutable $occurred_at
 */
class CommercialCatalogPublicationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'business_type_id',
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
            'business_type_id' => 'integer',
            'version_id' => 'integer',
            'previous_published_version_id' => 'integer',
            'actor_user_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $version = CommercialCatalogVersion::query()->find($event->version_id);

            if (
                !$version instanceof CommercialCatalogVersion
                || $version->status !== \App\Domain\Business\Enums\CommercialCatalogVersionStatus::Published
                || (int) $version->business_type_id !== (int) $event->business_type_id
                || (int) $version->published_by_user_id !== (int) $event->actor_user_id
                || !hash_equals((string) $version->snapshot_checksum, (string) $event->published_snapshot_checksum)
                || !hash_equals((string) data_get($version->metadata, 'publication.published_snapshot_checksum', ''), (string) $event->published_snapshot_checksum)
                || !hash_equals((string) data_get($version->metadata, 'publication.approved_candidate_checksum', ''), (string) $event->approved_candidate_checksum)
                || !hash_equals((string) data_get($version->metadata, 'publication.source_checksum', ''), (string) $event->source_checksum)
                || (string) data_get($version->metadata, 'publication.event_type', '') !== (string) $event->event_type
            ) {
                throw new LogicException('A commercial catalog publication event must match a published version and its recorded evidence.');
            }
        });

        static::updating(function (): never {
            throw new LogicException('Commercial catalog publication events are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Commercial catalog publication events cannot be deleted.');
        });
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /** @return BelongsTo<CommercialCatalogVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CommercialCatalogVersion::class, 'version_id');
    }

    /** @return BelongsTo<CommercialCatalogVersion, $this> */
    public function previousPublishedVersion(): BelongsTo
    {
        return $this->belongsTo(CommercialCatalogVersion::class, 'previous_published_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
