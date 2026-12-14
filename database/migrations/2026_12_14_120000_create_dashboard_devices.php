<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The phones and computers that open the dashboard. A device the owner has not approved waits on a page until he
 * approves it (or is signed out if he refuses it). The device is known by a long-lived cookie, kept only as a hash.
 */
class CreateDashboardDevices extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dashboard_devices')) return;
        Schema::create('dashboard_devices', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->char('token_hash', 64)->unique(); $t->unsignedBigInteger('user_id');
            $t->string('status', 20); $t->string('label', 120); $t->string('user_agent', 500)->nullable(); $t->string('ip', 45)->nullable();
            $t->boolean('grandfathered')->default(false); $t->unsignedBigInteger('decided_by')->nullable(); $t->timestamp('decided_at')->nullable();
            $t->timestamp('last_seen_at')->nullable(); $t->timestamps();
            $t->index(['status', 'created_at']); $t->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_devices');
    }
}
