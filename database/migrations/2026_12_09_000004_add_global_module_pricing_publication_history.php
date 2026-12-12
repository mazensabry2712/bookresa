<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('global_module_pricing_versions', function (Blueprint $table): void {
            $table->foreignId('published_by_user_id')
                ->nullable()
                ->after('approved_by_user_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('published_at')->nullable()->after('approved_at');
        });

        Schema::create('global_module_pricing_publication_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')
                ->unique()
                ->constrained('global_module_pricing_versions')
                ->restrictOnDelete();
            $table->foreignId('previous_published_version_id')->nullable();
            $table->foreign('previous_published_version_id', 'gmp_events_prev_version_fk')
                ->references('id')
                ->on('global_module_pricing_versions')
                ->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 24);
            $table->char('approved_candidate_checksum', 64);
            $table->char('published_snapshot_checksum', 64);
            $table->char('source_checksum', 64);
            $table->text('reason')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['event_type', 'occurred_at'], 'global_module_pricing_publications_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_module_pricing_publication_events');

        Schema::table('global_module_pricing_versions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('published_by_user_id');
            $table->dropColumn('published_at');
        });
    }
};
