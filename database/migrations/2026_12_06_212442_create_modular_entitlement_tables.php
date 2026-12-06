<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->string('pricing_mode', 24)
                ->default('included_only');

            $table->boolean('business_type_restricted')
                ->default(false);

            $table->index('pricing_mode', 'modules_pricing_mode_idx');
            $table->index('business_type_restricted', 'modules_business_type_restricted_idx');
        });

        Schema::create('module_prices', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->cascadeOnDelete();

            $table->char('currency', 3);
            $table->string('billing_period', 16);
            $table->unsignedBigInteger('amount_minor');

            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(
                ['module_id', 'currency', 'billing_period', 'is_active', 'starts_at'],
                'module_prices_lookup_idx',
            );
        });

        Schema::create('module_business_types', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->cascadeOnDelete();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(
                ['module_id', 'business_type_id'],
                'module_business_types_unique',
            );

            $table->index('business_type_id', 'module_business_types_type_idx');
        });

        Schema::create('tenant_module_entitlements', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->cascadeOnDelete();

            $table->string('source', 24);
            $table->string('status', 24)->default('active');

            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();

            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('billing_period', 16)->nullable();

            $table->json('price_snapshot')->nullable();

            $table->string('reference', 100);

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('revoked_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('reason')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['tenant_id', 'module_id', 'source', 'reference'],
                'tenant_module_entitlements_reference_unique',
            );

            $table->index(
                ['tenant_id', 'module_id', 'status', 'starts_at', 'ends_at'],
                'tenant_module_entitlements_access_idx',
            );

            $table->index(
                ['tenant_id', 'source', 'status'],
                'tenant_module_entitlements_source_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_module_entitlements');
        Schema::dropIfExists('module_business_types');
        Schema::dropIfExists('module_prices');

        Schema::table('modules', function (Blueprint $table): void {
            $table->dropIndex('modules_pricing_mode_idx');
            $table->dropIndex('modules_business_type_restricted_idx');

            $table->dropColumn([
                'pricing_mode',
                'business_type_restricted',
            ]);
        });
    }
};
