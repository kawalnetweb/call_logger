<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per call sent by the app.
     */
    public function up(): void
    {
        Schema::create('call_logs', function (Blueprint $table) {
            $table->id();
            // Call history outlives the phone: block a device with calls from being deleted.
            $table->foreignId('call_device_id')->constrained('call_devices')->restrictOnDelete();
            $table->unsignedBigInteger('employee_id')->index();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('device_call_id', 64);
            $table->string('phone_raw', 32);
            $table->string('phone', 20)->index();
            $table->string('phone_last10', 10)->index();
            $table->enum('type', ['outgoing', 'incoming', 'missed', 'rejected']);
            $table->dateTime('started_at')->index();
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedTinyInteger('sim_slot')->nullable();
            $table->unsignedBigInteger('enquiry_id')->nullable()->index();
            $table->enum('match_type', ['auto', 'manual'])->nullable();
            $table->enum('recording_status', ['pending', 'uploaded', 'not_found', 'not_applicable'])->default('not_applicable');
            $table->string('recording_path')->nullable();
            $table->string('recording_name')->nullable();
            $table->unsignedInteger('recording_size')->nullable();
            $table->unsignedInteger('recording_duration')->nullable();
            $table->unsignedTinyInteger('recording_match_score')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['call_device_id', 'device_call_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_logs');
    }
};
