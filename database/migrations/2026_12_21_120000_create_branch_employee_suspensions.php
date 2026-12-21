<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee stopped from work for a while (إيقاف): from starts_on through ends_on (still stopped while it is empty).
 * Those days earn no salary and take no attendance; the employee keeps his place and returns with إرجاع للعمل.
 */
class CreateBranchEmployeeSuspensions extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('branch_employee_suspensions')) return;
        Schema::create('branch_employee_suspensions', function (Blueprint $t) {
            $t->bigIncrements('id'); $t->string('branch', 30); $t->unsignedBigInteger('employee_id');
            $t->date('starts_on'); $t->date('ends_on')->nullable(); $t->string('reason', 255)->nullable();
            $t->unsignedInteger('revision')->default(1); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedBigInteger('ended_by')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'starts_on']); $t->index(['branch', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_employee_suspensions');
    }
}
