<?php

namespace App\Domain\Business\Models;

use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable catalog snapshot used by the controlled draft/approval/publish workflow.
 *
 * @property int $business_type_id
 * @property int $version
 * @property CommercialCatalogVersionStatus $status
 * @property array<string, mixed> $snapshot
 * @property string $snapshot_checksum
 * @property CarbonImmutable|null $published_at
 */
class CommercialCatalogVersion extends Model
{
    protected $fillable = [
        'business_type_id',
        'version',
        'status',
        'snapshot',
        'snapshot_checksum',
        'change_summary',
        'validation_report',
        'source_version_id',
        'created_by_user_id',
        'submitted_by_user_id',
        'approved_by_user_id',
        'published_by_user_id',
        'submitted_at',
        'approved_at',
        'published_at',
        'superseded_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => CommercialCatalogVersionStatus::class,
            'snapshot' => 'array',
            'validation_report' => 'array',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if (
                $version->getRawOriginal('status') === CommercialCatalogVersionStatus::Published->value
                && ($version->isDirty('snapshot') || $version->isDirty('snapshot_checksum'))
            ) {
                throw new LogicException('A published commercial catalog snapshot is immutable.');
            }
        });
    }

    /** @return BelongsTo<BusinessType, $this> */
    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    /** @return BelongsTo<self, $this> */
    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_user_id');
    }
}
