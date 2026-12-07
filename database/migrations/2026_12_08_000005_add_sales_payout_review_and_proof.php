<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_commission_payouts', function (Blueprint $table): void {
            $table->string('status', 24)->default('transferred')->after('paid_at');
            $table->foreignId('reviewed_by')->nullable()
                ->after('created_by')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_notes')->nullable()->after('reviewed_at');
            $table->string('proof_path', 512)->nullable()->after('review_notes');
            $table->string('proof_original_name', 255)->nullable()->after('proof_path');
            $table->string('proof_mime_type', 127)->nullable()->after('proof_original_name');
            $table->unsignedBigInteger('proof_size_bytes')->nullable()->after('proof_mime_type');

            $table->index(['status', 'created_at'], 'sales_commission_payouts_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales_commission_payouts', function (Blueprint $table): void {
            $table->dropIndex('sales_commission_payouts_status_created_idx');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'status',
                'reviewed_at',
                'review_notes',
                'proof_path',
                'proof_original_name',
                'proof_mime_type',
                'proof_size_bytes',
            ]);
        });
    }
};
