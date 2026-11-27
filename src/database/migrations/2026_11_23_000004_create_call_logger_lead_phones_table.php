<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Last 10 digits of every lead's phone, indexed, so matching a call is an index
     * lookup instead of a regex scan of the host's leads table. Kept in sync by
     * model events (LeadPhoneIndex) and rebuilt by call-logger:index-leads.
     */
    public function up(): void
    {
        Schema::create('call_logger_lead_phones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id')->unique();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('last10', 10);
            $table->index(['client_id', 'last10']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logger_lead_phones');
    }
};
