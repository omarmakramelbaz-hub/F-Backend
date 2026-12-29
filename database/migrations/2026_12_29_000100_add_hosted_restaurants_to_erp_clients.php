<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Restaurants whose dashboards open from the main site itself, each with its own database. */
class AddHostedRestaurantsToErpClients extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('erp_clients') || Schema::hasColumn('erp_clients', 'hosted_ready_at')) return;
        Schema::table('erp_clients', function (Blueprint $t) {
            $t->boolean('hosted')->default(false);
            $t->string('owner_email', 190)->nullable();
            $t->boolean('hosted_started')->default(false);
            $t->timestamp('hosted_ready_at')->nullable();
        });
    }

    public function down()
    {
        // The restaurants' databases stay where they are, and so does the record of them.
    }
}
