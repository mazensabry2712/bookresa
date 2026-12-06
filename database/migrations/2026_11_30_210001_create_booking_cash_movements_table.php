<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('reference', 32);
            $table->string('type', 20);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('external_reference', 128)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['booking_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('bookings')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'reference'], 'booking_cash_movements_reference_unique');
            $table->unique(['tenant_id', 'external_reference'], 'booking_cash_movements_external_reference_unique');
            $table->index(['tenant_id', 'booking_id', 'type'], 'booking_cash_movements_booking_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_cash_movements');
    }
};
