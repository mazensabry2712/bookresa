<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_feature_selections', function (Blueprint $table): void {
            $table->foreignId('business_type_module_price_id')
                ->nullable()
                ->after('module_price_id')
                ->constrained('business_type_module_prices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_feature_selections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('business_type_module_price_id');
        });
    }
};
