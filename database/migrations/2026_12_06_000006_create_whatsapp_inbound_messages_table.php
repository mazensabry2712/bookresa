<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_inbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_number_id', 100);
            $table->string('provider_message_id', 100);
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('sender', 20);
            $table->string('status', 24)->default('processing');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->unsignedBigInteger('assistant_message_id')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 180)->nullable();
            $table->timestamps();

            $table->unique(
                ['phone_number_id', 'provider_message_id'],
                'whatsapp_inbound_phone_message_unique',
            );
            $table->index(['tenant_id', 'received_at'], 'whatsapp_inbound_tenant_received_index');
            $table->index(['status', 'received_at'], 'whatsapp_inbound_status_received_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_inbound_messages');
    }
};
