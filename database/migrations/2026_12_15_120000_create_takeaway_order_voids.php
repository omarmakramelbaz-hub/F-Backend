<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cashier invoices the owner cancelled: one recorded by mistake is taken out of sales, profit, the stock and the drawer.
 * The invoice itself is removed; this keeps a full copy of it, who cancelled it and why. Its operation number stays
 * here too, so a device that sends the same invoice again never records it a second time.
 */
class CreateTakeawayOrderVoids extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('takeaway_order_voids')) return;
        Schema::create('takeaway_order_voids', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('order_id')->unique();
            $t->string('branch', 40);
            $t->unsignedBigInteger('cashier_id');
            $t->uuid('request_key');
            $t->string('number', 60);
            $t->date('business_date');
            $t->unsignedBigInteger('total_cents');
            $t->bigInteger('cash_cents');
            $t->unsignedBigInteger('voided_by');
            $t->string('reason', 300);
            $t->longText('snapshot');
            $t->timestamps();
            $t->unique(['branch', 'cashier_id', 'request_key'], 'takeaway_void_request_unique');
            $t->index(['branch', 'business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('takeaway_order_voids');
    }
}
