<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id')->constrained('sales_representatives')->restrictOnDelete();
            $table->foreignId('lead_id')->constrained('sales_leads')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('payment_id')->unique()->constrained('payments')->restrictOnDelete();
            $table->string('commission_type', 20);
            $table->unsignedBigInteger('base_amount_minor');
            $table->unsignedInteger('rate_basis_points');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending');
            $table->string('payout_reference', 128)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('earned_at');
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['representative_id', 'status'], 'sales_commissions_rep_status_index');
            $table->index(['tenant_id', 'earned_at'], 'sales_commissions_tenant_earned_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_commissions');
    }
};
