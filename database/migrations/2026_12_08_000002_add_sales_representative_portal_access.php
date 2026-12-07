<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_representatives', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->after('id');
            $table->boolean('portal_access_enabled')->default(false)->after('status');
        });

        Schema::table('sales_representatives', function (Blueprint $table): void {
            $table->foreign('user_id', 'sales_representatives_user_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
            $table->unique('user_id', 'sales_representatives_user_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sales_representatives', function (Blueprint $table): void {
            $table->dropForeign('sales_representatives_user_fk');
            $table->dropUnique('sales_representatives_user_unique');
            $table->dropColumn(['user_id', 'portal_access_enabled']);
        });
    }
};
