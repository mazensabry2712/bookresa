<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_type_prices', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->char('currency', 3);
            $table->string('billing_period', 16);
            $table->unsignedBigInteger('amount_minor');
            $table->boolean('is_complimentary')->default(false);
            $table->text('reason')->nullable();
            $table->string('application_scope', 24)->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(
                ['business_type_id', 'currency', 'billing_period', 'is_active', 'starts_at'],
                'business_type_prices_lookup_idx',
            );
        });

        Schema::create('business_type_module_rules', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->cascadeOnDelete();

            $table->string('availability', 24);
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['business_type_id', 'module_id'],
                'business_type_module_rules_unique',
            );

            $table->index(
                ['business_type_id', 'availability', 'display_order'],
                'business_type_module_rules_catalog_idx',
            );
        });

        Schema::create('business_type_module_prices', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->cascadeOnDelete();

            $table->char('currency', 3);
            $table->string('billing_period', 16);
            $table->unsignedBigInteger('amount_minor');
            $table->string('application_scope', 24)->default('both');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(
                ['business_type_id', 'module_id', 'currency', 'billing_period', 'is_active', 'starts_at'],
                'business_type_module_prices_lookup_idx',
            );
        });

        Schema::create('business_type_price_rules', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->string('name', 160);
            $table->string('configuration_key', 64);
            $table->json('module_keys')->nullable();
            $table->string('rule_type', 24);
            $table->unsignedBigInteger('value_minor')->nullable();
            $table->unsignedSmallInteger('percentage_basis_points')->nullable();
            $table->char('currency', 3);
            $table->string('billing_period', 16);
            $table->string('application_scope', 24)->default('both');
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->useCurrent();
            $table->timestamp('ends_at')->nullable();

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(
                ['business_type_id', 'currency', 'billing_period', 'is_active', 'starts_at'],
                'business_type_price_rules_lookup_idx',
            );

            $table->index(
                ['business_type_id', 'configuration_key', 'priority'],
                'business_type_price_rules_match_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_type_price_rules');
        Schema::dropIfExists('business_type_module_prices');
        Schema::dropIfExists('business_type_module_rules');
        Schema::dropIfExists('business_type_prices');
    }
};
