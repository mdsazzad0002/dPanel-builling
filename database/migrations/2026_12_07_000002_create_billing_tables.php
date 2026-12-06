<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('company', 100)->nullable();
            $table->string('phone', 20);
            $table->string('address');
            $table->string('city', 50);
            $table->string('state', 50)->nullable();
            $table->string('postcode', 20)->nullable();
            $table->char('country', 2);
            $table->string('tax_number', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->boolean('once_per_client')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->char('currency', 3);
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        // Name, package and prices are copies: the plan may change or go later.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_name', 100);
            $table->string('package_slug', 100);
            $table->string('cycle', 20);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('setup_fee')->default(0);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('unpaid')->index();
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount')->default(0);
            $table->string('tax_name', 30)->nullable();
            // Hundredths of a percent: 750 is 7.5%.
            $table->unsignedInteger('tax_rate')->default(0);
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('total');
            $table->json('seller');
            $table->json('client');
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 30);
            // Ours, sent to the gateway.
            $table->string('reference', 30)->unique();
            // The gateway's checkout, before there is a transaction.
            $table->string('external_id', 100)->nullable();
            $table->string('transaction_id', 100)->nullable();
            // What the customer says they paid with; not proven, so not unique.
            $table->string('customer_reference', 100)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->string('note', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'transaction_id']);
            $table->index(['gateway', 'external_id']);
        });

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->string('key', 30)->primary();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_sandbox')->default(true);
            $table->json('currencies')->nullable();
            $table->text('config')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payment_gateways', 'payments', 'invoice_items', 'invoices', 'order_items', 'orders', 'coupons', 'client_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
