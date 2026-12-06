<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url')->unique();
            $table->string('client_id');
            $table->text('secret');
            $table->text('api_token')->nullable();
            $table->boolean('verify_tls')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('max_accounts')->nullable();
            $table->string('status', 20)->default('unknown');
            $table->string('pending_status', 20)->nullable();
            $table->unsignedSmallInteger('pending_count')->default(0);
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('server_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedInteger('response_ms')->nullable();
            $table->json('metrics')->nullable();
            $table->json('problems')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['server_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_checks');
        Schema::dropIfExists('servers');
    }
};
