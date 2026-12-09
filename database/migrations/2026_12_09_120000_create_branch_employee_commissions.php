<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who serves customers on sale invoices (a barber, for instance) and the share of his month's sales he earns.
 * Like salaries, a row applies from its month on; a closed month keeps the terms it was closed with.
 */
class CreateBranchEmployeeCommissions extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branch_employee_commissions')) return;
        Schema::create('branch_employee_commissions', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->string('branch', 30); $t->unsignedBigInteger('employee_id'); $t->string('effective_month', 7);
            $t->boolean('serves_invoices')->default(false); $t->unsignedSmallInteger('rate_bps')->default(0);
            $t->unsignedInteger('revision')->default(1); $t->unsignedBigInteger('actor_id')->nullable(); $t->timestamps();
            $t->unique(['employee_id', 'effective_month']); $t->index(['branch', 'effective_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_employee_commissions');
    }
}
