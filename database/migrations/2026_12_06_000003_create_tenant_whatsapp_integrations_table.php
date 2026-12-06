<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_whatsapp_integrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('waba_id', 100);
            $table->string('phone_number_id', 100)->unique();
            $table->string('display_phone_number', 40)->nullable();
            $table->string('verified_name', 160)->nullable();
            $table->text('access_token_encrypted');
            $table->boolean('is_enabled')->default(true);
            $table->char('service_message_period', 7)->nullable();
            $table->unsignedSmallInteger('service_messages_reserved')->default(0);
            $table->timestamp('last_webhook_received_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->index(['is_enabled', 'phone_number_id'], 'tenant_whatsapp_integrations_enabled_phone_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_whatsapp_integrations');
    }
};
