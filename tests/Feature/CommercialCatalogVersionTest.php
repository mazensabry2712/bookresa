<?php

use App\Domain\Business\Enums\CommercialCatalogVersionStatus;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Business\Models\CommercialCatalogVersion;
use App\Domain\Platform\Models\PlatformAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('commercial catalog versions persist detached snapshots with unique industry version numbers', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'catalog-version-test',
        'name' => ['en' => 'Catalog Version Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $admin = User::factory()->create();

    PlatformAdmin::query()->create([
        'user_id' => $admin->getKey(),
        'is_active' => true,
    ]);

    $snapshot = [
        'schema_version' => 1,
        'business_type' => ['id' => $businessType->getKey(), 'slug' => $businessType->slug],
        'base_prices' => [],
        'module_rules' => [],
        'module_prices' => [],
        'price_rules' => [],
    ];

    $version = CommercialCatalogVersion::query()->create([
        'business_type_id' => $businessType->getKey(),
        'version' => 1,
        'status' => CommercialCatalogVersionStatus::Draft,
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        'created_by_user_id' => $admin->getKey(),
    ]);

    expect($version->fresh()->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($version->fresh()->snapshot)->toBe($snapshot)
        ->and($version->fresh()->createdBy->is($admin))->toBeTrue();

    expect(fn () => CommercialCatalogVersion::query()->create([
        'business_type_id' => $businessType->getKey(),
        'version' => 1,
        'status' => CommercialCatalogVersionStatus::Draft,
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

test('published commercial catalog snapshots cannot be mutated', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'immutable-catalog-test',
        'name' => ['en' => 'Immutable Catalog Test'],
        'description' => [],
        'default_modules' => [],
        'is_active' => true,
    ]);

    $snapshot = ['schema_version' => 1, 'base_prices' => []];

    $version = CommercialCatalogVersion::query()->create([
        'business_type_id' => $businessType->getKey(),
        'version' => 1,
        'status' => CommercialCatalogVersionStatus::Published,
        'snapshot' => $snapshot,
        'snapshot_checksum' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
        'published_at' => now(),
    ]);

    expect(fn () => $version->forceFill([
        'snapshot' => ['schema_version' => 1, 'base_prices' => [['amount_minor' => 999999]]],
    ])->save())->toThrow(LogicException::class, 'immutable');

    expect($version->fresh()->snapshot)->toBe($snapshot);
});


test('catalog capture creates sequential detached snapshots with canonical checksums', function (): void {
    $businessType = BusinessType::query()->create([
        'slug' => 'snapshot-capture-test',
        'name' => ['en' => 'Snapshot Capture Test'],
        'description' => ['en' => 'Initial description'],
        'default_modules' => [],
        'is_active' => true,
    ]);
    $actor = User::factory()->create();
    $service = app(\App\Domain\Business\Services\CommercialCatalogVersionService::class);

    $first = $service->captureDraft($businessType, $actor, 'Initial commercial baseline');

    expect($first->version)->toBe(1)
        ->and($first->status)->toBe(CommercialCatalogVersionStatus::Draft)
        ->and($first->snapshot['business_type']['slug'])->toBe('snapshot-capture-test')
        ->and($first->snapshot_checksum)->toMatch('/^[a-f0-9]{64}$/')
        ->and($first->created_by_user_id)->toBe($actor->getKey());

    $businessType->update([
        'name' => ['en' => 'Updated Snapshot Capture Test'],
    ]);

    $second = $service->captureDraft($businessType->fresh(), $actor, 'Updated industry metadata');

    expect($second->version)->toBe(2)
        ->and($second->snapshot['business_type']['name']['en'])->toBe('Updated Snapshot Capture Test')
        ->and($first->fresh()->snapshot['business_type']['name']['en'])->toBe('Snapshot Capture Test')
        ->and($second->snapshot_checksum)->not->toBe($first->snapshot_checksum);
});
