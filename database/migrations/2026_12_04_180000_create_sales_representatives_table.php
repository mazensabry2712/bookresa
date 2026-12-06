<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_representatives', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->nullable()->unique('sales_representatives_email_unique');
            $table->string('phone', 40)->nullable();
            $table->string('referral_code', 24)->unique();
            $table->string('level', 24)->default('trainee');
            $table->string('status', 20)->default('active');
            $table->foreignId('manager_id')->nullable()->constrained('sales_representatives')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'level'], 'sales_representatives_status_level_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_representatives');
    }
};
