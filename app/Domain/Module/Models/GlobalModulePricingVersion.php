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
 * @property int|null $published_by_user_id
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

                $validation = $version->validation_report;
                $validationMatchesCandidate = is_array($validation)
                    && ($validation['valid'] ?? false) === true
                    && hash_equals((string) $version->snapshot_checksum, (string) ($validation['candidate_checksum'] ?? ''))
                    && hash_equals((string) $version->source_checksum, (string) ($validation['source_checksum'] ?? ''));

                if (
                    $originalStatus === GlobalModulePricingVersionStatus::Draft
                    && $version->status === GlobalModulePricingVersionStatus::Validated
                    && !$validationMatchesCandidate
                ) {
                    throw new LogicException('A global pricing version cannot become Validated without a matching successful validation report.');
                }

                if (
                    $originalStatus === GlobalModulePricingVersionStatus::Validated
                    && (
                        !$validationMatchesCandidate
                        || $version->submitted_by_user_id === null
                        || $version->submitted_at === null
                        || !hash_equals(
                            (string) $version->snapshot_checksum,
                            (string) data_get($version->metadata, 'submitted_checksum', ''),
                        )
                    )
                ) {
                    throw new LogicException('A global pricing version cannot enter Pending Approval without current validation and submission evidence.');
                }

                if ($originalStatus === GlobalModulePricingVersionStatus::PendingApproval) {
                    $review = data_get($version->metadata, 'review_preview');
                    $decision = data_get($version->metadata, 'review_decision');
                    $reviewerId = (int) data_get($review, 'reviewer_id', 0);
                    $reviewEvidenceMatches = is_array($review)
                        && $reviewerId > 0
                        && $reviewerId !== (int) $version->created_by_user_id
                        && $reviewerId !== (int) $version->submitted_by_user_id
                        && hash_equals((string) $version->snapshot_checksum, (string) ($review['candidate_checksum'] ?? ''))
                        && hash_equals((string) $version->source_checksum, (string) ($review['source_checksum'] ?? ''))
                        && filled($review['impact_fingerprint'] ?? null);

                    if (
                        !$validationMatchesCandidate
                        || !$reviewEvidenceMatches
                        || !is_array($decision)
                        || (int) ($decision['reviewer_id'] ?? 0) !== $reviewerId
                        || !hash_equals((string) $version->snapshot_checksum, (string) ($decision['candidate_checksum'] ?? ''))
                        || !hash_equals((string) $version->source_checksum, (string) ($decision['source_checksum'] ?? ''))
                        || !hash_equals((string) ($review['impact_fingerprint'] ?? ''), (string) ($decision['impact_fingerprint'] ?? ''))
                    ) {
                        throw new LogicException('A global pricing decision requires current validation and a matching independent review preview.');
                    }

                    if (
                        $version->status === GlobalModulePricingVersionStatus::Approved
                        && (
                            ($decision['action'] ?? null) !== 'approved'
                            || $version->approved_by_user_id === null
                            || (int) $version->approved_by_user_id !== $reviewerId
                            || $version->approved_at === null
                        )
                    ) {
                        throw new LogicException('A global pricing version cannot be Approved without the independent reviewer decision.');
                    }

                    if (
                        $version->status === GlobalModulePricingVersionStatus::Rejected
                        && (
                            ($decision['action'] ?? null) !== 'rejected'
                            || $version->approved_by_user_id !== null
                            || $version->approved_at !== null
                            || mb_strlen(trim((string) ($decision['reason'] ?? ''))) < 8
                        )
                    ) {
                        throw new LogicException('A global pricing version cannot be Rejected without a reasoned independent reviewer decision.');
                    }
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
                && $version->published_by_user_id !== null
                && $version->published_at !== null
                && (int) $version->published_by_user_id !== (int) $version->created_by_user_id
                && (int) $version->published_by_user_id !== (int) $version->submitted_by_user_id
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

        static::deleting(function (): never {
            throw new LogicException('Global module pricing versions are retained permanently for audit and rollback history.');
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
