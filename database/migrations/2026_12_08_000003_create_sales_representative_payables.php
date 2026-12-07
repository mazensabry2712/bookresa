<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_representative_payables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id')
                ->constrained('sales_representatives')
                ->restrictOnDelete();
            $table->string('type', 40);
            $table->string('description', 160);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('paid_amount_minor')->default(0);
            $table->char('currency', 3);
            $table->string('status', 24)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['representative_id', 'status'], 'sales_rep_payables_rep_status_idx');
            $table->index(['status', 'due_at'], 'sales_rep_payables_status_due_idx');
        });

        Schema::create('sales_representative_payable_payout_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payout_id')
                ->constrained('sales_commission_payouts')
                ->cascadeOnDelete();
            $table->foreignId('payable_id')
                ->constrained('sales_representative_payables')
                ->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['payout_id', 'payable_id'], 'sales_rep_payable_payout_unique');
            $table->index(['payable_id', 'created_at'], 'sales_rep_payable_payout_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_representative_payable_payout_items');
        Schema::dropIfExists('sales_representative_payables');
    }
};
