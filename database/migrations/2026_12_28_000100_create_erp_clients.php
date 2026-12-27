<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The restaurants that use GO ERP, on the main owner's dashboard only; no other table is touched. */
class CreateErpClients extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('erp_clients')) Schema::create('erp_clients', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 120);
            $t->string('domain', 190)->unique();
            $t->string('owner_name', 120)->nullable();
            $t->string('owner_phone', 30)->nullable();
            $t->unsignedInteger('yearly_fee')->default(0);
            $t->date('paid_until');
            $t->unsignedTinyInteger('grace_days')->default(7);
            $t->string('status', 12)->default('active');
            $t->text('secret'); // Encrypted.
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('delivered_revision')->default(0);
            $t->unsignedBigInteger('last_issued_at')->default(0);
            $t->timestamp('delivered_at')->nullable();
            $t->string('delivery_error', 40)->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('erp_client_events')) Schema::create('erp_client_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('client_id')->index();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 20);
            $t->string('detail', 190)->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('erp_client_events');
        Schema::dropIfExists('erp_clients');
    }
}
