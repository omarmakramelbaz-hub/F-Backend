<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A hosted restaurant's own domain, and whether the server has connected it yet. */
class AddSiteDomainToErpClients extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('erp_clients') || Schema::hasColumn('erp_clients', 'site_domain')) return;
        Schema::table('erp_clients', function (Blueprint $t) {
            $t->string('site_domain', 190)->nullable()->unique();
            $t->timestamp('site_domain_ready_at')->nullable();
            $t->string('site_domain_error', 20)->nullable();
        });
    }

    public function down()
    {
        // The domains already given to restaurants are kept.
    }
}
