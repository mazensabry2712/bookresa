<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_feature_billing_accounts', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tenant_id')
                ->unique('workspace_feature_billing_accounts_tenant_unique')
                ->constrained('tenants')
                ->cascadeOnDelete();

            $table->char('currency', 3);
            $table->string('status', 24)->default('trialing');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('billing_anchor_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('next_invoice_at')->nullable();
            $table->timestamp('last_invoice_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_invoice_at'], 'workspace_feature_accounts_due_idx');
        });

        Schema::create('workspace_feature_selections', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();

            $table->foreignId('billing_account_id')
                ->constrained('workspace_feature_billing_accounts')
                ->cascadeOnDelete();

            $table->foreignId('module_id')
                ->constrained('modules')
                ->restrictOnDelete();

            $table->foreignId('module_price_id')
                ->nullable()
                ->constrained('module_prices')
                ->nullOnDelete();

            $table->foreignId('selected_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('reference', 64)->unique();
            $table->string('status', 32)->default('pending_invoice');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('billing_period', 16)->default('monthly');
            $table->json('price_snapshot');

            $table->timestamp('selected_at')->useCurrent();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('next_invoice_at')->nullable();

            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancellation_requested_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(
                ['tenant_id', 'module_id', 'status'],
                'workspace_feature_selections_workspace_module_idx',
            );

            $table->index(
                ['billing_account_id', 'status', 'next_invoice_at'],
                'workspace_feature_selections_invoice_due_idx',
            );
        });

        Schema::create('workspace_feature_invoices', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();

            $table->foreignId('billing_account_id')
                ->constrained('workspace_feature_billing_accounts')
                ->restrictOnDelete();

            $table->string('reference', 64)->unique();
            $table->string('invoice_number', 48)->unique();
            $table->string('idempotency_key', 100)->unique();
            $table->string('status', 24)->default('draft');
            $table->char('currency', 3);

            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();

            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->unsignedBigInteger('refunded_minor')->default(0);

            $table->json('pricing_snapshot')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['billing_account_id', 'period_start', 'period_end'],
                'workspace_feature_invoice_period_unique',
            );

            $table->index(
                ['tenant_id', 'status', 'due_at'],
                'workspace_feature_invoices_workspace_due_idx',
            );
        });

        Schema::create('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();

            $table->foreignId('invoice_id')
                ->constrained('workspace_feature_invoices')
                ->cascadeOnDelete();

            $table->foreignId('selection_id')
                ->constrained('workspace_feature_selections')
                ->restrictOnDelete();

            $table->foreignId('module_id')
                ->nullable()
                ->constrained('modules')
                ->nullOnDelete();

            $table->string('module_key', 120);
            $table->json('module_name');
            $table->text('description')->nullable();

            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_amount_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('billing_period', 16);

            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->json('price_snapshot');

            $table->timestamps();

            $table->unique(
                ['invoice_id', 'selection_id'],
                'workspace_feature_invoice_line_selection_unique',
            );

            $table->index(
                ['tenant_id', 'module_key'],
                'workspace_feature_invoice_lines_module_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_feature_invoice_lines');
        Schema::dropIfExists('workspace_feature_invoices');
        Schema::dropIfExists('workspace_feature_selections');
        Schema::dropIfExists('workspace_feature_billing_accounts');
    }
};
