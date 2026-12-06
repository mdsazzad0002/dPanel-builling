<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('server_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 100);
            $table->string('name');
            $table->unsignedInteger('storage_mb');
            $table->unsignedInteger('websites');
            $table->unsignedInteger('databases');
            $table->unsignedInteger('mailboxes');
            $table->unsignedInteger('bandwidth_gb');
            $table->timestamps();
            $table->unique(['server_id', 'slug']);
        });

        Schema::table('servers', function (Blueprint $table) {
            $table->timestamp('packages_synced_at')->nullable()->after('last_checked_at');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('package_slug', 100);
            $table->json('features')->nullable();
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('cycle', 20);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('setup_fee')->default(0);
            $table->timestamps();
            $table->unique(['plan_id', 'currency', 'cycle']);
        });

        Schema::create('plan_server', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->primary(['plan_id', 'server_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_server');
        Schema::dropIfExists('plan_prices');
        Schema::dropIfExists('plans');
        Schema::table('servers', fn (Blueprint $table) => $table->dropColumn('packages_synced_at'));
        Schema::dropIfExists('server_packages');
    }
};
