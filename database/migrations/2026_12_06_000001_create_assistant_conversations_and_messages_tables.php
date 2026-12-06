<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id');
            $table->string('channel', 20)->default('web');
            $table->string('status', 24)->default('active');
            $table->string('current_step', 40)->default('welcome');
            $table->json('state')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('handoff_requested_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'tenant_id'], 'assistant_conversations_id_tenant_unique');
            $table->unique(['tenant_id', 'public_id'], 'assistant_conversations_tenant_public_unique');
            $table->index(
                ['tenant_id', 'status', 'last_message_at'],
                'assistant_conversations_tenant_status_last_message_index',
            );
        });

        Schema::create('assistant_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('conversation_id');
            $table->string('sender_type', 16);
            $table->text('body');
            $table->string('client_message_id', 100)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign(['conversation_id', 'tenant_id'], 'assistant_messages_conversation_tenant_foreign')
                ->references(['id', 'tenant_id'])
                ->on('assistant_conversations')
                ->cascadeOnDelete();

            $table->unique(
                ['tenant_id', 'conversation_id', 'sender_type', 'client_message_id'],
                'assistant_messages_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'conversation_id', 'created_at'],
                'assistant_messages_tenant_conversation_created_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
