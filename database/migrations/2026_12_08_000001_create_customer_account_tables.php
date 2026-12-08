<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('customer_account_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('customer_account_customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_account_id')
                ->constrained('customer_accounts')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('tenant_id');
            $table->timestamp('linked_at');
            $table->timestamps();

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();

            $table->foreign(['customer_id', 'tenant_id'])
                ->references(['id', 'tenant_id'])
                ->on('customers')
                ->cascadeOnDelete();

            $table->unique('customer_id');
            $table->unique(['customer_account_id', 'tenant_id', 'customer_id'], 'customer_account_profile_unique');
            $table->index(['customer_account_id', 'tenant_id'], 'customer_account_tenant_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_account_customers');
        Schema::dropIfExists('customer_account_password_reset_tokens');
        Schema::dropIfExists('customer_accounts');
    }
};
