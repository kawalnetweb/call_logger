<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Click-to-call: a "Call" click in the CRM rings the counsellor's phone through
     * a push message; the call that follows is linked to the lead it came from.
     */
    public function up(): void
    {
        Schema::create('call_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->index();
            $table->unsignedBigInteger('employee_id')->index();
            $table->unsignedBigInteger('enquiry_id')->index();
            $table->unsignedBigInteger('call_device_id')->nullable();
            $table->string('phone', 32);
            $table->string('phone_last10', 10);
            // pending: no phone reachable yet; sent: push delivered to FCM; dialed: counsellor
            // tapped it; linked: the call arrived and was linked; expired / failed.
            $table->enum('status', ['pending', 'sent', 'dialed', 'linked', 'expired', 'failed'])->default('pending');
            $table->unsignedBigInteger('call_log_id')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['employee_id', 'phone_last10', 'status']);
        });

        Schema::table('call_devices', function (Blueprint $table) {
            // Firebase Cloud Messaging token of the app on this phone.
            $table->string('push_token', 512)->nullable()->after('token_id');
        });

        // Calls linked through a click-to-call request.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            DB::statement("ALTER TABLE call_logs MODIFY match_type ENUM('auto', 'manual', 'click_to_call') NULL");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            DB::statement("UPDATE call_logs SET match_type = 'manual' WHERE match_type = 'click_to_call'");
            DB::statement("ALTER TABLE call_logs MODIFY match_type ENUM('auto', 'manual') NULL");
        }
        Schema::table('call_devices', fn(Blueprint $table) => $table->dropColumn('push_token'));
        Schema::dropIfExists('call_requests');
    }
};
