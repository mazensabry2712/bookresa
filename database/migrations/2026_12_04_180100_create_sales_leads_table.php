<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('representative_id')->constrained('sales_representatives')->restrictOnDelete();
            $table->foreignId('tenant_id')->nullable()->unique()->constrained('tenants')->restrictOnDelete();
            $table->string('business_name', 160);
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('business_type', 80)->nullable();
            $table->string('source', 32)->default('manual');
            $table->string('status', 24)->default('new');
            $table->text('notes')->nullable();
            $table->timestamp('next_follow_up_at')->nullable();
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['representative_id', 'status'], 'sales_leads_rep_status_index');
            $table->index(['status', 'created_at'], 'sales_leads_status_created_index');
            $table->index(['email', 'phone'], 'sales_leads_contact_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_leads');
    }
};
