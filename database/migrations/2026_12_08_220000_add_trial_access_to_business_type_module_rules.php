<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_type_module_rules', function (Blueprint $table): void {
            $table->boolean('trial_access_enabled')
                ->default(false)
                ->after('availability');
        });
    }

    public function down(): void
    {
        Schema::table('business_type_module_rules', function (Blueprint $table): void {
            $table->dropColumn('trial_access_enabled');
        });
    }
};
