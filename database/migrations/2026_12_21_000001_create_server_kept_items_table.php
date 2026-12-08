<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Looked at on the sync page and left as it is on the panel.
        Schema::create('server_kept_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // The panel's ID of an account or website, or the slug of a package.
            $table->string('ref', 100);
            $table->timestamps();
            $table->unique(['server_id', 'kind', 'ref']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_kept_items');
    }
};
