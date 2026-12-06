<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the automation has done for an invoice, so it does it once.
        Schema::create('invoice_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->timestamp('created_at')->nullable();
            $table->unique(['invoice_id', 'kind']);
        });

        Schema::table('services', function (Blueprint $table) {
            // Suspended because this invoice was not paid; paying it opens the account again.
            $table->foreignId('suspended_for_invoice_id')->nullable()->after('suspend_reason')->constrained('invoices')->nullOnDelete();
        });

        // Only the templates that the staff changed; the others come from the code.
        Schema::create('email_templates', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_for_invoice_id');
        });
        Schema::dropIfExists('invoice_notices');
    }
};
