<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_representative_commission_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id');
            $table->foreign('representative_id', 'sales_rep_comm_policy_rep_fk')
                ->references('id')
                ->on('sales_representatives')
                ->restrictOnDelete();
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

            $table->unique(
                ['representative_id', 'effective_from'],
                'sales_rep_commission_policy_effective_unique',
            );
            $table->index(
                ['representative_id', 'effective_from', 'effective_until'],
                'sales_rep_commission_policy_effective_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_representative_commission_policies');
    }
};
