<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_module_pricing_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version');
            $table->string('status', 24)->default('draft');
            $table->json('source_snapshot');
            $table->json('snapshot');
            $table->char('snapshot_checksum', 64);
            $table->char('source_checksum', 64);
            $table->text('change_summary')->nullable();
            $table->json('validation_report')->nullable();

            $table->foreignId('source_version_id')
                ->nullable()
                ->constrained('global_module_pricing_versions')
                ->nullOnDelete();

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique('version', 'global_module_pricing_versions_version_unique');
            $table->index(['status', 'created_at'], 'global_module_pricing_versions_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_module_pricing_versions');
    }
};
