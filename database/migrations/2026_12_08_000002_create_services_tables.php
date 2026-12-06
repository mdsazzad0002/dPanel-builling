<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('server_id')->nullable()->constrained()->nullOnDelete();
            // What dPanel knows the account by. Random, so it never meets an old one.
            $table->string('external_id', 60)->unique();
            $table->unsignedBigInteger('panel_user_id')->nullable();
            $table->string('plan_name', 100);
            $table->string('package_slug', 100);
            $table->string('cycle', 20);
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('pending')->index();
            $table->string('suspend_reason')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('next_due_at')->nullable()->index();
            // Until then a terminated account can be restored.
            $table->timestamp('delete_after')->nullable();
            $table->timestamps();
        });

        Schema::create('service_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kind', 20)->default('new');
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('fulfilled_at')->nullable();
            $table->string('error', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
            $table->dropColumn(['kind', 'fulfilled_at', 'error']);
        });
        Schema::dropIfExists('service_events');
        Schema::dropIfExists('services');
    }
};
