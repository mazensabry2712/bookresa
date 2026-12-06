<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_service_message_usages', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_number_id', 100);
            $table->char('service_period', 7);
            $table->unsignedSmallInteger('reserved_messages')->default(0);
            $table->timestamps();

            $table->unique(
                ['phone_number_id', 'service_period'],
                'whatsapp_service_usage_phone_period_unique',
            );
        });

        DB::table('tenant_whatsapp_integrations')
            ->whereNotNull('service_message_period')
            ->where('service_messages_reserved', '>', 0)
            ->orderBy('id')
            ->each(function (object $integration): void {
                DB::table('whatsapp_service_message_usages')->insertOrIgnore([
                    'phone_number_id' => $integration->phone_number_id,
                    'service_period' => $integration->service_message_period,
                    'reserved_messages' => $integration->service_messages_reserved,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_service_message_usages');
    }
};
