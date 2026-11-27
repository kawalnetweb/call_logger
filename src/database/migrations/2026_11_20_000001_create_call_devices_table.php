<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per phone running the Call Logger app.
     */
    public function up(): void
    {
        Schema::create('call_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->index();
            $table->unsignedBigInteger('client_id')->nullable()->index();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('install_id', 64)->unique();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('brand', 50)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('android_version', 20)->nullable();
            $table->string('app_version', 20)->nullable();
            $table->json('permissions')->nullable();
            $table->unsignedInteger('pending_count')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_call_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_devices');
    }
};
