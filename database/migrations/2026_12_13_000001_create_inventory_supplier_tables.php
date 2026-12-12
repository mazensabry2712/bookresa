<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 180);
            $table->string('legal_name', 180)->nullable();
            $table->string('tax_registration_number', 80)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('website', 255)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country_code', 2)->default('EG');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'name'], 'inventory_suppliers_status_name_idx');
            $table->index(['tenant_id', 'tax_registration_number'], 'inventory_suppliers_tax_idx');
        });

        Schema::create('inventory_supplier_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->string('name', 160);
            $table->string('job_title', 120)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'supplier_id', 'is_primary'], 'inventory_supplier_contacts_primary_idx');
            $table->foreign(['supplier_id', 'tenant_id'], 'inventory_supplier_contacts_supplier_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_suppliers')->restrictOnDelete();
        });

        Schema::create('inventory_supplier_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('product_id');
            $table->string('supplier_sku', 64)->nullable();
            $table->unsignedBigInteger('unit_cost_minor');
            $table->char('currency', 3)->default('EGP');
            $table->decimal('minimum_order_quantity', 14, 3)->unsigned()->default(1);
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->date('effective_from');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'supplier_id', 'product_id', 'effective_from'], 'inventory_supplier_prices_history_idx');
            $table->foreign(['supplier_id', 'tenant_id'], 'inventory_supplier_prices_supplier_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_suppliers')->restrictOnDelete();
            $table->foreign(['product_id', 'tenant_id'], 'inventory_supplier_prices_product_tenant_fk')
                ->references(['id', 'tenant_id'])->on('inventory_products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_supplier_prices');
        Schema::dropIfExists('inventory_supplier_contacts');
        Schema::dropIfExists('inventory_suppliers');
    }
};
