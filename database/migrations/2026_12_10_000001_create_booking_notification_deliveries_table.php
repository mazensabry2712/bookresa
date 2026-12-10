<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('booking_id');
            $table->string('kind', 32);
            $table->string('channel', 32);
            $table->char('delivery_key', 64);
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('starts_at');
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->uuid('dispatch_token')->nullable();
            $table->text('last_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['booking_id', 'tenant_id'], 'booking_notification_deliveries_booking_fk')
                ->references(['id', 'tenant_id'])
                ->on('bookings')
                ->cascadeOnDelete();

            $table->unique(
                ['booking_id', 'kind', 'channel', 'delivery_key'],
                'booking_notification_deliveries_dedupe_unique',
            );
            $table->index(
                ['status', 'available_at', 'id'],
                'booking_notification_deliveries_outbox_idx',
            );
            $table->index(
                ['tenant_id', 'booking_id', 'kind'],
                'booking_notification_deliveries_tenant_booking_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_notification_deliveries');
    }
};
