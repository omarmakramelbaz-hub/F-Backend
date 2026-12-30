<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Accounts of traders who keep their books here: customers, suppliers, expenses, profit and partners. New tables only. */
class CreateTraderAccounts extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('trader_accounts')) Schema::create('trader_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('mobile', 20)->unique(); // 1xxxxxxxxx, as DashboardLoginIdentity::mobile() writes it.
            $t->string('password');
            $t->boolean('active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });
        if (!Schema::hasTable('trader_parties')) Schema::create('trader_parties', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->string('kind', 10); // customer, supplier
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'kind', 'name']);
        });
        if (!Schema::hasTable('trader_products')) Schema::create('trader_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->string('name', 120);
            $t->timestamps();
            $t->unique(['account_id', 'name']);
        });
        if (!Schema::hasTable('trader_partners')) Schema::create('trader_partners', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'name']);
        });
        // A partner's percentage from a day on, until his next row; an earlier day keeps the percentage it had.
        if (!Schema::hasTable('trader_partner_shares')) Schema::create('trader_partner_shares', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->index();
            $t->unsignedBigInteger('partner_id');
            $t->date('from_day');
            $t->unsignedInteger('share_bp'); // Hundredths of one percent.
            $t->timestamps();
            $t->unique(['partner_id', 'from_day']);
        });
        // Every operation, once. A wrong one is cancelled and stays in sight; nothing here is ever deleted.
        if (!Schema::hasTable('trader_movements')) Schema::create('trader_movements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->string('kind', 10); // sale, collect, purchase, pay, expense, withdraw, open_owes, open_has
            $t->unsignedBigInteger('party_id')->nullable()->index();
            $t->unsignedBigInteger('partner_id')->nullable()->index();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->unsignedBigInteger('quantity_millis')->default(0);
            $t->unsignedBigInteger('unit_price_cents')->default(0);
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('total_cents');
            $t->string('note', 190)->nullable();
            $t->string('request_id', 36);
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'request_id']);
            $t->index(['account_id', 'kind', 'created_at']);
        });
    }

    public function down()
    {
        // A trader's books are kept.
    }
}
