<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            // The customer at that time: the accounts on both servers have their email.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_server_id')->nullable()->constrained('servers')->nullOnDelete();
            $table->foreignId('to_server_id')->nullable()->constrained('servers')->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->string('package_slug', 100);
            // The account on the new server, once it is made.
            $table->unsignedBigInteger('panel_user_id')->nullable();
            $table->string('panel_email')->nullable();
            // The websites and how far each one is; null until they are looked up.
            $table->json('sites')->nullable();
            $table->string('error', 500)->nullable();
            // Where the account is that the service does not use: the new one
            // until the move is confirmed, the old one after that.
            $table->foreignId('extra_server_id')->nullable()->constrained('servers')->nullOnDelete();
            // Set once that account is closed: dPanel deletes it after this time.
            $table->timestamp('delete_after')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_transfers');
    }
};
