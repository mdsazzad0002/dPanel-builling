<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->string('type', 20)->default('dpanel')->after('name');
            // Proxmox: node, storage, bridge, templates. Nothing secret.
            $table->json('config')->nullable()->after('api_token');
        });

        Schema::table('server_packages', function (Blueprint $table) {
            // Only for virtual servers; storage_mb is then the disk.
            $table->unsignedSmallInteger('cpu_cores')->nullable()->after('name');
            $table->unsignedInteger('memory_mb')->nullable()->after('cpu_cores');
        });

        Schema::create('ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
            $table->string('address', 45);
            $table->unsignedTinyInteger('prefix');
            $table->string('gateway', 45);
            $table->foreignId('service_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['server_id', 'address']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            // What the customer chose at checkout, such as the operating system.
            $table->json('options')->nullable()->after('setup_fee');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->unsignedInteger('vm_id')->nullable()->after('panel_user_id');
            $table->string('os', 50)->nullable()->after('vm_id');
            $table->string('hostname', 63)->nullable()->after('os');
            $table->text('root_password')->nullable()->after('hostname');
        });
    }

    public function down(): void
    {
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn(['vm_id', 'os', 'hostname', 'root_password']));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('options'));
        Schema::dropIfExists('ip_addresses');
        Schema::table('server_packages', fn (Blueprint $table) => $table->dropColumn(['cpu_cores', 'memory_mb']));
        Schema::table('servers', fn (Blueprint $table) => $table->dropColumn(['type', 'config']));
    }
};
