<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_commission_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('acquisition_rate_basis_points');
            $table->unsignedSmallInteger('renewal_rate_basis_points');
            $table->unsignedTinyInteger('renewal_limit')->default(6);
            $table->unsignedSmallInteger('renewal_window_months')->default(6);
            $table->unsignedSmallInteger('attribution_window_days')->default(14);
            $table->boolean('subscriptions_enabled')->default(true);
            $table->boolean('feature_invoices_enabled')->default(false);
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            $table->text('change_reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('effective_from', 'sales_commission_policies_effective_unique');
            $table->index(['effective_from', 'effective_until'], 'sales_commission_policies_effective_index');
        });

        Schema::table('sales_representatives', function (Blueprint $table): void {
            $table->unsignedSmallInteger('acquisition_rate_basis_points_override')->nullable()->after('level');
            $table->unsignedSmallInteger('renewal_rate_basis_points_override')->nullable()->after('acquisition_rate_basis_points_override');
        });

        Schema::table('sales_commissions', function (Blueprint $table): void {
            $table->dropForeign(['subscription_id']);
        });

        Schema::table('sales_commissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('subscription_id')->nullable()->change();
            $table->string('payable_type')->nullable()->after('subscription_id');
            $table->unsignedBigInteger('payable_id')->nullable()->after('payable_type');
            $table->unsignedBigInteger('paid_amount_minor')->default(0)->after('amount_minor');
            $table->index(['payable_type', 'payable_id'], 'sales_commissions_payable_index');
        });

        Schema::table('sales_commissions', function (Blueprint $table): void {
            $table->foreign('subscription_id')
                ->references('id')
                ->on('subscriptions')
                ->restrictOnDelete();
        });

        DB::table('sales_commissions')
            ->orderBy('id')
            ->chunkById(200, function ($commissions): void {
                $payments = DB::table('payments')
                    ->whereIn('id', $commissions->pluck('payment_id')->all())
                    ->get(['id', 'payable_type', 'payable_id'])
                    ->keyBy('id');

                foreach ($commissions as $commission) {
                    $payment = $payments->get($commission->payment_id);
                    DB::table('sales_commissions')->where('id', $commission->id)->update([
                        'payable_type' => $payment?->payable_type,
                        'payable_id' => $payment?->payable_id,
                        'paid_amount_minor' => $commission->status === 'paid' ? $commission->amount_minor : 0,
                    ]);
                }
            });

        Schema::create('sales_commission_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id')->constrained('sales_representatives')->restrictOnDelete();
            $table->char('currency', 3);
            $table->unsignedBigInteger('total_amount_minor');
            $table->string('payout_method', 24);
            $table->string('payout_reference', 128)->unique();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index(['representative_id', 'currency', 'paid_at'], 'sales_commission_payouts_rep_paid_index');
        });

        Schema::create('sales_commission_payout_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payout_id')->constrained('sales_commission_payouts')->cascadeOnDelete();
            $table->foreignId('commission_id')->constrained('sales_commissions')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
            $table->unique(['payout_id', 'commission_id'], 'sales_commission_payout_items_unique');
            $table->index('commission_id', 'sales_commission_payout_items_commission_index');
        });

        DB::table('sales_commissions')
            ->where('status', 'paid')
            ->orderBy('id')
            ->chunkById(100, function ($commissions): void {
                foreach ($commissions as $commission) {
                    $legacyReference = trim((string) ($commission->payout_reference ?? ''));
                    $paidAt = $commission->paid_at ?? $commission->updated_at ?? now();
                    $payoutId = DB::table('sales_commission_payouts')->insertGetId([
                        'representative_id' => $commission->representative_id,
                        'currency' => strtoupper((string) $commission->currency),
                        'total_amount_minor' => $commission->amount_minor,
                        'payout_method' => 'other',
                        'payout_reference' => 'LEGACY-SALES-COMMISSION-'.$commission->id,
                        'notes' => $legacyReference !== ''
                            ? 'Migrated legacy external reference: '.$legacyReference
                            : 'Migrated legacy commission marked as paid.',
                        'created_by' => $commission->paid_by,
                        'paid_at' => $paidAt,
                        'created_at' => $commission->created_at ?? now(),
                        'updated_at' => $commission->updated_at ?? now(),
                    ]);
                    DB::table('sales_commission_payout_items')->insert([
                        'payout_id' => $payoutId,
                        'commission_id' => $commission->id,
                        'amount_minor' => $commission->amount_minor,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_commissions') && DB::table('sales_commissions')->whereNull('subscription_id')->exists()) {
            throw new RuntimeException('Cannot roll back while feature-invoice commissions exist. Preserve the new ledger tables and roll forward instead.');
        }

        if (
            Schema::hasTable('sales_commissions')
            && DB::table('sales_commissions')->where('paid_amount_minor', '>', 0)
                ->whereRaw('paid_amount_minor <> amount_minor')->exists()
        ) {
            throw new RuntimeException('Cannot roll back while partial payouts or post-refund overpayments exist.');
        }

        Schema::dropIfExists('sales_commission_payout_items');
        Schema::dropIfExists('sales_commission_payouts');

        Schema::table('sales_commissions', function (Blueprint $table): void {
            $table->dropIndex('sales_commissions_payable_index');
            $table->dropColumn(['payable_type', 'payable_id', 'paid_amount_minor']);
            $table->unsignedBigInteger('subscription_id')->nullable(false)->change();
        });

        Schema::table('sales_commissions', function (Blueprint $table): void {
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->restrictOnDelete();
        });

        Schema::table('sales_representatives', function (Blueprint $table): void {
            $table->dropColumn(['acquisition_rate_basis_points_override', 'renewal_rate_basis_points_override']);
        });

        Schema::dropIfExists('sales_commission_policies');
    }
};