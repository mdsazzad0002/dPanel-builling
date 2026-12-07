<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // What was given back, or is on its way back.
            $table->unsignedBigInteger('refunded')->default(0)->after('amount');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->string('to', 20);
            $table->string('status', 20)->index();
            $table->unsignedBigInteger('amount');
            // Ours, sent to the gateway; theirs comes back.
            $table->string('reference', 30)->unique();
            $table->string('external_id', 100)->nullable();
            $table->string('reason')->nullable();
            $table->string('problem', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamps();
        });

        // Rows are only added. The balance is their sum, for each currency.
        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('amount');
            $table->string('reason');
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['user_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credits');
        Schema::dropIfExists('refunds');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('refunded'));
    }
};
