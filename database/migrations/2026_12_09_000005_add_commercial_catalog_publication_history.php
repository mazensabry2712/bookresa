<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commercial_catalog_versions', function (Blueprint $table): void {
            $table->json('source_snapshot')->nullable()->after('snapshot');
            $table->char('source_checksum', 64)->nullable()->after('snapshot_checksum');
        });

        Schema::create('commercial_catalog_publication_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_type_id')
                ->constrained('business_types')
                ->restrictOnDelete();
            $table->foreignId('version_id')
                ->unique()
                ->constrained('commercial_catalog_versions')
                ->restrictOnDelete();
            $table->foreignId('previous_published_version_id')->nullable();
            $table->foreign('previous_published_version_id', 'cc_events_prev_version_fk')
                ->references('id')
                ->on('commercial_catalog_versions')
                ->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 24);
            $table->char('approved_candidate_checksum', 64);
            $table->char('published_snapshot_checksum', 64);
            $table->char('source_checksum', 64);
            $table->text('reason')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['business_type_id', 'event_type', 'occurred_at'], 'commercial_catalog_publications_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_catalog_publication_events');

        Schema::table('commercial_catalog_versions', function (Blueprint $table): void {
            $table->dropColumn(['source_snapshot', 'source_checksum']);
        });
    }
};
