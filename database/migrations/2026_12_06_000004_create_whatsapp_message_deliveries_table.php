<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_message_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('integration_id')->constrained('tenant_whatsapp_integrations')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $table->foreignId('assistant_message_id')->unique()->constrained('assistant_messages')->cascadeOnDelete();
            $table->string('recipient', 32);
            $table->string('provider_message_id', 160)->nullable()->unique();
            $table->string('status', 32)->default('pending');
            $table->timestamp('service_window_expires_at')->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 180)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'integration_id', 'status'], 'whatsapp_deliveries_tenant_integration_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_deliveries');
    }
};
