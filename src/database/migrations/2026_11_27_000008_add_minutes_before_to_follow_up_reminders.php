<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'call_follow_up_reminders';
    // Laravel's generated name is 66 characters; MySQL allows 64.
    private const UNIQUE = 'call_fu_reminders_due_offset_unique';

    /**
     * Several reminders per follow-up (config remind_before_minutes, e.g. [10, 0]):
     * one row per due time and offset. Existing rows count as the reminder at the
     * time. Each step is skipped when already done (MySQL cannot roll back DDL).
     */
    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            if (!Schema::hasColumn(self::TABLE, 'minutes_before')) {
                $table->unsignedSmallInteger('minutes_before')->default(0)->after('due_at');
            }
            if (!Schema::hasIndex(self::TABLE, 'call_follow_up_reminders_follow_up_id_index')) {
                $table->index('follow_up_id');
            }
            if (Schema::hasIndex(self::TABLE, 'call_follow_up_reminders_follow_up_id_due_at_unique')) {
                $table->dropUnique(['follow_up_id', 'due_at']);
            }
            if (!Schema::hasIndex(self::TABLE, self::UNIQUE)) {
                $table->unique(['follow_up_id', 'due_at', 'minutes_before'], self::UNIQUE);
            }
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropUnique(self::UNIQUE);
            $table->unique(['follow_up_id', 'due_at']);
            $table->dropIndex(['follow_up_id']);
            $table->dropColumn('minutes_before');
        });
    }
};
