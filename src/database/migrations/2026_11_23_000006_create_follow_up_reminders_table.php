<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Follow-up reminders pushed to phones, one row per follow-up and due time, so a
     * reminder goes out once and again only when the follow-up is moved to a new time.
     */
    public function up(): void
    {
        Schema::create('call_follow_up_reminders', function (Blueprint $table) {
            $table->id();
            // Row in the host's follow-up table (config call-logger.follow_ups.model).
            $table->unsignedBigInteger('follow_up_id');
            $table->unsignedBigInteger('employee_id')->index();
            $table->unsignedBigInteger('enquiry_id')->nullable();
            $table->dateTime('due_at');
            // sent: pushed to the phone; no_phone: the user has no phone connected; failed.
            $table->enum('status', ['sent', 'no_phone', 'failed']);
            $table->string('error')->nullable();
            $table->timestamps();

            $table->unique(['follow_up_id', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_follow_up_reminders');
    }
};
