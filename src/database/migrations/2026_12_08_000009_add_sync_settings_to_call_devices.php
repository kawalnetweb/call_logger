<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the phone sends, set in the CRM (Devices → Sync settings). null = everything. */
    public function up(): void
    {
        if (!Schema::hasColumn('call_devices', 'sync_settings')) {
            Schema::table('call_devices', fn(Blueprint $table) => $table->json('sync_settings')->nullable()->after('permissions'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('call_devices', 'sync_settings')) {
            Schema::table('call_devices', fn(Blueprint $table) => $table->dropColumn('sync_settings'));
        }
    }
};
