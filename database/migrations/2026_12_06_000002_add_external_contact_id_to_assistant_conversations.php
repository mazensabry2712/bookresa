<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table): void {
            $table->string('external_contact_id', 100)->nullable()->after('channel');
            $table->index(
                ['tenant_id', 'channel', 'external_contact_id', 'status'],
                'assistant_conversations_external_contact_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table): void {
            $table->dropIndex('assistant_conversations_external_contact_index');
            $table->dropColumn('external_contact_id');
        });
    }
};
