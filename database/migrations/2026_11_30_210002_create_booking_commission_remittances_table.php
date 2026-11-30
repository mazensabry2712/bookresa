<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_commission_remittances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('booking_commission_allocation_id')
                ->constrained('booking_commission_allocations')
                ->restrictOnDelete();
            $table->string('reference', 32);
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('external_reference', 128);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reference'], 'booking_commission_remittances_reference_unique');
            $table->unique(['tenant_id', 'external_reference'], 'booking_commission_remittances_external_reference_unique');
            $table->index(
                ['tenant_id', 'booking_commission_allocation_id', 'type'],
                'booking_commission_remittances_allocation_type_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_commission_remittances');
    }
};
