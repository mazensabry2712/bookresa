<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_feature_billing_accounts', function (Blueprint $table): void {
            $table->foreignId('business_type_price_id')->nullable();
            $table->foreign('business_type_price_id', 'wfb_type_price_fk')
                ->references('id')
                ->on('business_type_prices')
                ->nullOnDelete();

            $table->string('base_subscription_status', 24)->nullable();
            $table->string('billing_period', 16)->nullable();
            $table->json('base_price_snapshot')->nullable();
            $table->timestamp('base_grace_ends_at')->nullable();

            $table->index(
                ['base_subscription_status', 'next_invoice_at'],
                'workspace_feature_base_subscription_due_idx',
            );
        });

        Schema::table('workspace_feature_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('adjustment_minor')
                ->default(0)
                ->after('discount_minor');
        });

        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            // MariaDB will not drop an index while a foreign key still depends on it.
            // Remove the FK first, then replace the old invoice/selection uniqueness rule.
            $table->dropForeign(['selection_id']);
            $table->dropUnique('workspace_feature_invoice_line_selection_unique');
            $table->foreignId('selection_id')->nullable()->change();
            $table->foreign('selection_id')
                ->references('id')
                ->on('workspace_feature_selections')
                ->restrictOnDelete();

            $table->string('line_type', 32)->default('module_addon');
            $table->string('line_key', 160)->nullable();
            $table->foreignId('business_type_price_id')->nullable();
            $table->foreign('business_type_price_id', 'wfil_type_price_fk')
                ->references('id')
                ->on('business_type_prices')
                ->nullOnDelete();

            $table->foreignId('business_type_module_price_id')->nullable();
            $table->foreign('business_type_module_price_id', 'wfil_bt_module_price_fk')
                ->references('id')
                ->on('business_type_module_prices')
                ->nullOnDelete();
        });

        DB::table('workspace_feature_invoice_lines')
            ->whereNotNull('selection_id')
            ->orderBy('id')
            ->chunkById(100, function ($lines): void {
                foreach ($lines as $line) {
                    DB::table('workspace_feature_invoice_lines')
                        ->where('id', $line->id)
                        ->update([
                            'line_key' => 'module-addon:'.$line->selection_id,
                        ]);
                }
            });

        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->string('line_key', 160)->nullable(false)->change();
            $table->unique(
                ['invoice_id', 'line_key'],
                'workspace_feature_invoice_line_key_unique',
            );
        });
    }

    public function down(): void
    {
        if (DB::table('workspace_feature_invoice_lines')->where('line_type', '!=', 'module_addon')->exists()) {
            throw new RuntimeException(
                'Cannot roll back industry base invoice lines while non-add-on invoice lines exist.',
            );
        }

        if (DB::table('workspace_feature_invoice_lines')->whereNull('selection_id')->exists()) {
            throw new RuntimeException(
                'Cannot restore required feature selections while invoice lines without selections exist.',
            );
        }

        Schema::table('workspace_feature_invoice_lines', function (Blueprint $table): void {
            $table->dropUnique('workspace_feature_invoice_line_key_unique');
            $table->dropForeign('wfil_type_price_fk');
            $table->dropForeign('wfil_bt_module_price_fk');
            $table->dropForeign(['selection_id']);
            $table->dropColumn(['line_type', 'line_key', 'business_type_price_id', 'business_type_module_price_id']);
            $table->foreignId('selection_id')
                ->nullable(false)
                ->change();
            $table->unique(
                ['invoice_id', 'selection_id'],
                'workspace_feature_invoice_line_selection_unique',
            );
            $table->foreign('selection_id')
                ->references('id')
                ->on('workspace_feature_selections')
                ->restrictOnDelete();
        });

        Schema::table('workspace_feature_invoices', function (Blueprint $table): void {
            $table->dropColumn('adjustment_minor');
        });

        Schema::table('workspace_feature_billing_accounts', function (Blueprint $table): void {
            $table->dropIndex('workspace_feature_base_subscription_due_idx');
            $table->dropForeign('wfb_type_price_fk');
            $table->dropColumn([
                'business_type_price_id',
                'base_subscription_status',
                'billing_period',
                'base_price_snapshot',
                'base_grace_ends_at',
            ]);
        });
    }
};
