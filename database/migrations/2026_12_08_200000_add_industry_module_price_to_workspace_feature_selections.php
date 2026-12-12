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
                ->after('module_price_id');

            $table->foreign('business_type_module_price_id', 'wfs_bt_module_price_fk')
                ->references('id')
                ->on('business_type_module_prices')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('workspace_feature_selections', function (Blueprint $table): void {
            $table->dropForeign('wfs_bt_module_price_fk');
            $table->dropColumn('business_type_module_price_id');
        });
    }
};
