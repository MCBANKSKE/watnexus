<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Short, unique M-Pesa Paybill account number, e.g. WN7K3QX.
            $table->string('billing_account', 20)->nullable()->unique()->after('status');
            // Money received but not yet used for a plan (over/under-payments).
            $table->decimal('billing_balance', 12, 2)->default(0)->after('billing_account');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            // Null for Paybill payments whose account number matched no company.
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->foreignId('company_subscription_id')->nullable()->constrained('company_subscriptions')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider')->default('mpesa');
            $table->string('method')->default('stk'); // stk (phone prompt), paybill (customer paid via menu), manual (recorded by staff)
            $table->string('account_number', 20)->nullable();
            $table->string('status')->default('pending'); // pending, paid, failed, cancelled
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('KES');
            $table->string('phone', 20)->nullable();
            $table->string('merchant_request_id')->nullable();
            $table->string('checkout_request_id')->nullable()->unique();
            $table->string('receipt_number')->nullable()->unique();
            $table->string('result_code')->nullable();
            $table->string('result_description')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['billing_account']);
            $table->dropColumn(['billing_account', 'billing_balance']);
        });
    }
};
