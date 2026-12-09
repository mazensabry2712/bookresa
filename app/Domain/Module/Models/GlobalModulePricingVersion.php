<?php

namespace App\Domain\Module\Models;

use App\Domain\Module\Enums\GlobalModulePricingVersionStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Platform-wide, detached pricing proposal. It is deliberately separate from
 * industry-scoped commercial catalog versions.
 *
 * @property int $version
 * @property GlobalModulePricingVersionStatus $status
 * @property array<string, mixed> $source_snapshot
 * @property array<string, mixed> $snapshot
 * @property string $snapshot_checksum
 * @property string $source_checksum
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $published_at
 */
class GlobalModulePricingVersion extends Model
{
    protected $fillable = [
        'version',
        'status',
        'source_snapshot',
        'snapshot',
        'snapshot_checksum',
        'source_checksum',
        'change_summary',
        'validation_report',
        'source_version_id',
        'created_by_user_id',
        'submitted_by_user_id',
        'approved_by_user_id',
        'submitted_at',
        'approved_at',
        'published_by_user_id',
        'published_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => GlobalModulePricingVersionStatus::class,
            'source_snapshot' => 'array',
            'snapshot' => 'array',
            'validation_report' => 'array',
            'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $version): void {
            if ($version->status !== GlobalModulePricingVersionStatus::Draft) {
                throw new LogicException('Global module pricing versions must be created as Draft and advance through the governed lifecycle.');
            }
        });

        static::updating(function (self $version): void {
            if ($version->isDirty('source_snapshot') || $version->isDirty('source_checksum')) {
                throw new LogicException('The captured global module pricing source baseline is immutable.');
            }

            $originalStatus = GlobalModulePricingVersionStatus::from(
                (string) $version->getRawOriginal('status'),
            );

            if ($version->isDirty('status')) {
                $allowedTransitions = match ($originalStatus) {
                    GlobalModulePricingVersionStatus::Draft => [GlobalModulePricingVersionStatus::Validated],
                    GlobalModulePricingVersionStatus::Validated => [GlobalModulePricingVersionStatus::PendingApproval],
                    GlobalModulePricingVersionStatus::PendingApproval => [
                        GlobalModulePricingVersionStatus::Approved,
                        GlobalModulePricingVersionStatus::Rejected,
                    ],
                    GlobalModulePricingVersionStatus::Approved => [GlobalModulePricingVersionStatus::Published],
                    GlobalModulePricingVersionStatus::Published => [GlobalModulePricingVersionStatus::Superseded],
                    default => [],
                };

                if (!in_array($version->status, $allowedTransitions, true)) {
                    throw new LogicException(sprintf(
                        'Invalid global pricing lifecycle transition from %s to %s.',
                        $originalStatus->value,
                        $version->status->value,
                    ));
                }
            }

            if (in_array($originalStatus, [
                GlobalModulePricingVersionStatus::Published,
                GlobalModulePricingVersionStatus::Superseded,
            ], true)) {
                $isSupersedingPublishedVersion = $originalStatus === GlobalModulePricingVersionStatus::Published
                    && $version->status === GlobalModulePricingVersionStatus::Superseded
                    && array_keys($version->getDirty()) === ['status'];

                if (!$isSupersedingPublishedVersion) {
                    throw new LogicException('Published global module pricing versions are immutable; only the Published to Superseded status transition is permitted.');
                }

                return;
            }

            if ($originalStatus === GlobalModulePricingVersionStatus::Rejected) {
                throw new LogicException('Rejected global module pricing versions are immutable.');
            }

            $isPublicationProjection = $originalStatus === GlobalModulePricingVersionStatus::Approved
                && $version->status === GlobalModulePricingVersionStatus::Published
                && hash_equals(
                    (string) $version->getRawOriginal('snapshot_checksum'),
                    (string) data_get($version->metadata, 'publication.approved_candidate_checksum', ''),
                );

            if ($originalStatus === GlobalModulePricingVersionStatus::Approved && !$isPublicationProjection) {
                throw new LogicException('An approved global pricing candidate can only change through its controlled publication projection.');
            }

            if (
                ($version->isDirty('snapshot') || $version->isDirty('snapshot_checksum'))
                && $originalStatus !== GlobalModulePricingVersionStatus::Draft
                && !$isPublicationProjection
            ) {
                throw new LogicException('A reviewed global module pricing candidate is immutable outside its controlled publication projection.');
            }
        });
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

    /** @return HasOne<GlobalModulePricingPublicationEvent, $this> */
    public function publicationEvent(): HasOne
    {
        return $this->hasOne(GlobalModulePricingPublicationEvent::class, 'version_id');
    }
}
