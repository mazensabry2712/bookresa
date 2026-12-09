<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_catalog_versions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->cascadeOnDelete();

            $table->unsignedInteger('version');
            $table->string('status', 24)->default('draft');
            $table->json('snapshot');
            $table->char('snapshot_checksum', 64);
            $table->text('change_summary')->nullable();
            $table->json('validation_report')->nullable();

            $table->foreignId('source_version_id')
                ->nullable()
                ->constrained('commercial_catalog_versions')
                ->nullOnDelete();

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['business_type_id', 'version'], 'commercial_catalog_versions_type_version_unique');
            $table->index(['business_type_id', 'status', 'created_at'], 'commercial_catalog_versions_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_catalog_versions');
    }
};
