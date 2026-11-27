<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * App logins create Sanctum tokens, and Sanctum 3+ writes expires_at. Hosts
     * upgraded from Sanctum 2 can still have the old table; add the column only
     * where it is missing (a no-op everywhere else).
     */
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens') && !Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->timestamp('expires_at')->nullable()->after('last_used_at');
            });
        }
    }

    /** Left in place: the host's own Sanctum uses it too. */
    public function down(): void
    {
    }
};
