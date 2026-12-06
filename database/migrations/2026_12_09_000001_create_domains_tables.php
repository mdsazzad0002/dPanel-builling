<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrars', function (Blueprint $table) {
            $table->string('key', 30)->primary();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_sandbox')->default(true);
            $table->text('config')->nullable();
            $table->timestamps();
        });

        Schema::create('tlds', function (Blueprint $table) {
            $table->id();
            // Without the first dot: com, com.bd.
            $table->string('name', 63)->unique();
            $table->string('registrar', 30);
            $table->unsignedTinyInteger('max_years')->default(10);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        // For each year. No transfer price: transfers are not sold.
        Schema::create('tld_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tld_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->unsignedBigInteger('register');
            $table->unsignedBigInteger('renew');
            $table->unsignedBigInteger('transfer')->nullable();
            $table->timestamps();
            $table->unique(['tld_id', 'currency']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('tld_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 253)->index();
            // The name while this customer has it, so two can never have the same one.
            $table->string('claim', 253)->nullable()->unique();
            $table->string('registrar', 30);
            $table->string('status', 20)->default('pending')->index();
            $table->char('currency', 3);
            $table->json('nameservers')->nullable();
            $table->boolean('is_locked')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('domain_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tld_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->string('name', 253)->index();
            $table->string('registrar', 30);
            $table->unsignedTinyInteger('years');
            $table->unsignedBigInteger('amount');
            $table->json('nameservers')->nullable();
            $table->text('contact')->nullable();
            $table->text('auth_code')->nullable();
            // Set before the registrar is asked, so a repeat knows that it may have been done.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('expires_before')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('domain_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['domain_events', 'domain_orders', 'domains', 'tld_prices', 'tlds', 'registrars'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
