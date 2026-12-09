<?php

namespace App\Domain\Business\Models;

use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Immutable catalog snapshot used by the controlled draft/approval/publish workflow.
 *
 * @property int $business_type_id
 * @property int $version
 * @property CommercialCatalogVersionStatus $status
 * @property array<string, mixed> $source_snapshot
 * @property array<string, mixed> $snapshot
 * @property string|null $source_checksum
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
        'source_snapshot',
        'snapshot_checksum',
        'source_checksum',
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
            'source_snapshot' => 'array',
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
        static::creating(function (self $version): void {
            if ($version->status === CommercialCatalogVersionStatus::Draft) {
                return;
            }

            $snapshot = $version->snapshot;
            $sourceSnapshot = $version->source_snapshot;
            $checksumMatches = is_array($snapshot)
                && is_array($sourceSnapshot)
                && $version->source_checksum !== null
                && hash_equals((string) $version->source_checksum, hash('sha256', json_encode(
                    self::canonicalizeSnapshot($sourceSnapshot),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                )))
                && hash_equals((string) $version->source_checksum, (string) $version->snapshot_checksum)
                && hash_equals(
                    (string) $version->snapshot_checksum,
                    hash('sha256', json_encode(
                        self::canonicalizeSnapshot($snapshot),
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    )),
                );

            $isInitialBaseline = $version->status === CommercialCatalogVersionStatus::Published
                && $version->source_version_id === null
                && $version->published_by_user_id !== null
                && $version->published_at !== null
                && (int) $version->published_by_user_id === (int) $version->created_by_user_id
                && $version->approved_by_user_id === null
                && $version->submitted_by_user_id === null
                && mb_strlen(trim((string) data_get($version->metadata, 'publication.reason', ''))) >= 8
                && (string) data_get($version->metadata, 'publication.event_type', '') === 'baseline'
                && (int) data_get($version->metadata, 'publication.publisher_id', 0) === (int) $version->published_by_user_id
                && hash_equals(
                    (string) $version->snapshot_checksum,
                    (string) data_get($version->metadata, 'publication.approved_candidate_checksum', ''),
                )
                && hash_equals(
                    (string) $version->snapshot_checksum,
                    (string) data_get($version->metadata, 'publication.published_snapshot_checksum', ''),
                )
                && hash_equals(
                    (string) $version->source_checksum,
                    (string) data_get($version->metadata, 'publication.source_checksum', ''),
                );

            if (!$isInitialBaseline || !$checksumMatches) {
                throw new LogicException('Commercial catalog versions must be created as Draft. The only direct Published creation is an attested initial baseline.');
            }
        });

        static::updating(function (self $version): void {
            if ($version->isDirty('source_snapshot') || $version->isDirty('source_checksum')) {
                throw new LogicException('The captured commercial catalog source baseline is immutable.');
            }

            $originalStatus = CommercialCatalogVersionStatus::from(
                (string) $version->getRawOriginal('status'),
            );

            if ($version->isDirty('status')) {
                $allowedTransitions = match ($originalStatus) {
                    CommercialCatalogVersionStatus::Draft => [CommercialCatalogVersionStatus::Validated],
                    CommercialCatalogVersionStatus::Validated => [CommercialCatalogVersionStatus::PendingApproval],
                    CommercialCatalogVersionStatus::PendingApproval => [
                        CommercialCatalogVersionStatus::Approved,
                        CommercialCatalogVersionStatus::Rejected,
                    ],
                    CommercialCatalogVersionStatus::Approved => [CommercialCatalogVersionStatus::Published],
                    CommercialCatalogVersionStatus::Published => [CommercialCatalogVersionStatus::Superseded],
                    default => [],
                };

                if (!in_array($version->status, $allowedTransitions, true)) {
                    throw new LogicException(sprintf(
                        'Invalid commercial catalog lifecycle transition from %s to %s.',
                        $originalStatus->value,
                        $version->status->value,
                    ));
                }

                $validation = $version->validation_report;
                $validationMatches = is_array($validation)
                    && ($validation['valid'] ?? false) === true
                    && hash_equals((string) $version->snapshot_checksum, (string) ($validation['checksum'] ?? ''))
                    && $version->source_checksum !== null
                    && hash_equals((string) $version->source_checksum, (string) ($validation['source_checksum'] ?? ''));

                if (
                    $originalStatus === CommercialCatalogVersionStatus::Draft
                    && $version->status === CommercialCatalogVersionStatus::Validated
                    && !$validationMatches
                ) {
                    throw new LogicException('A commercial catalog cannot become Validated without a matching successful validation report.');
                }

                if (
                    $originalStatus === CommercialCatalogVersionStatus::Validated
                    && (
                        !$validationMatches
                        || $version->submitted_by_user_id === null
                        || $version->submitted_at === null
                        || !hash_equals(
                            (string) $version->snapshot_checksum,
                            (string) data_get($version->metadata, 'submitted_checksum', ''),
                        )
                        || !hash_equals(
                            (string) $version->source_checksum,
                            (string) data_get($version->metadata, 'submitted_source_checksum', ''),
                        )
                    )
                ) {
                    throw new LogicException('A commercial catalog cannot enter Pending Approval without current validation and submission evidence.');
                }

                if ($originalStatus === CommercialCatalogVersionStatus::PendingApproval) {
                    $decision = data_get($version->metadata, 'review_decision');
                    $evidence = data_get($version->metadata, 'renewal_impact_preview');
                    $reviewerId = (int) data_get($decision, 'reviewer_id', 0);
                    $candidateChecksum = (string) data_get($decision, 'candidate_checksum', '');
                    $sourceChecksum = (string) data_get($decision, 'source_checksum', '');
                    $impactFingerprint = (string) data_get($decision, 'impact_fingerprint', '');

                    if (
                        !$validationMatches
                        || !is_array($decision)
                        || $reviewerId < 1
                        || $reviewerId === (int) $version->created_by_user_id
                        || $reviewerId === (int) $version->submitted_by_user_id
                        || !hash_equals((string) $version->snapshot_checksum, $candidateChecksum)
                        || !hash_equals((string) $version->source_checksum, $sourceChecksum)
                        || !is_array($evidence)
                        || !hash_equals($impactFingerprint, (string) data_get($evidence, 'impact_fingerprint', ''))
                    ) {
                        throw new LogicException('A commercial catalog decision requires matching independent reviewer evidence.');
                    }

                    if (
                        $version->status === CommercialCatalogVersionStatus::Approved
                        && (
                            ($decision['action'] ?? null) !== 'approved'
                            || $version->approved_by_user_id === null
                            || (int) $version->approved_by_user_id !== $reviewerId
                            || $version->approved_at === null
                        )
                    ) {
                        throw new LogicException('A commercial catalog cannot be Approved without the independent reviewer decision.');
                    }

                    if (
                        $version->status === CommercialCatalogVersionStatus::Rejected
                        && (
                            ($decision['action'] ?? null) !== 'rejected'
                            || $version->approved_by_user_id !== null
                            || $version->approved_at !== null
                            || mb_strlen(trim((string) ($decision['reason'] ?? ''))) < 8
                        )
                    ) {
                        throw new LogicException('A commercial catalog cannot be Rejected without a reasoned independent reviewer decision.');
                    }
                }
            }

            if (in_array($originalStatus, [
                CommercialCatalogVersionStatus::Published,
                CommercialCatalogVersionStatus::Superseded,
            ], true)) {
                $isSuperseding = $originalStatus === CommercialCatalogVersionStatus::Published
                    && $version->status === CommercialCatalogVersionStatus::Superseded
                    && $version->superseded_at !== null
                    && array_keys($version->getDirty()) === ['status', 'superseded_at'];

                if (!$isSuperseding) {
                    throw new LogicException('Published commercial catalog versions are immutable; only Published to Superseded is permitted.');
                }

                return;
            }

            if ($originalStatus === CommercialCatalogVersionStatus::Rejected) {
                throw new LogicException('Rejected commercial catalog versions are immutable.');
            }

            $isPublicationProjection = $originalStatus === CommercialCatalogVersionStatus::Approved
                && $version->status === CommercialCatalogVersionStatus::Published
                && $version->published_by_user_id !== null
                && $version->published_at !== null
                && mb_strlen(trim((string) data_get($version->metadata, 'publication.reason', ''))) >= 8
                && hash_equals(
                    (string) $version->getRawOriginal('snapshot_checksum'),
                    (string) data_get($version->metadata, 'publication.approved_candidate_checksum', ''),
                )
                && hash_equals(
                    (string) $version->snapshot_checksum,
                    (string) data_get($version->metadata, 'publication.published_snapshot_checksum', ''),
                )
                && hash_equals(
                    (string) $version->source_checksum,
                    (string) data_get($version->metadata, 'publication.source_checksum', ''),
                )
                && (int) $version->published_by_user_id === (int) data_get($version->metadata, 'publication.publisher_id', 0);

            if ($originalStatus === CommercialCatalogVersionStatus::Approved && !$isPublicationProjection) {
                throw new LogicException('An approved commercial catalog can only change through its controlled publication projection.');
            }

            if (
                ($version->isDirty('snapshot') || $version->isDirty('snapshot_checksum'))
                && $originalStatus !== CommercialCatalogVersionStatus::Draft
                && !$isPublicationProjection
            ) {
                throw new LogicException('A reviewed commercial catalog candidate is immutable outside controlled publication.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Commercial catalog versions are retained permanently for audit and rollback history.');
        });
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function canonicalizeSnapshot(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonicalizeSnapshot($item);
            }
        }

        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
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

    /** @return HasOne<CommercialCatalogPublicationEvent, $this> */
    public function publicationEvent(): HasOne
    {
        return $this->hasOne(CommercialCatalogPublicationEvent::class, 'version_id');
    }
}
