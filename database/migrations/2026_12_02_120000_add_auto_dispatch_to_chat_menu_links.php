<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** «إرسال المنيو» automatic sending: what happened to each menu order after the customer's «موافق على الطلب». */
class AddAutoDispatchToChatMenuLinks extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('chat_menu_links') || Schema::hasColumn('chat_menu_links', 'auto_status')) return;
        Schema::table('chat_menu_links', function (Blueprint $table) {
            $table->string('auto_status', 20)->nullable();   // DISPATCHED | REVIEW | SKIPPED
            $table->string('auto_reason', 60)->nullable();
            $table->unsignedTinyInteger('auto_attempts')->default(0);
            $table->string('phone_key', 20)->nullable();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->timestamp('auto_at')->nullable();
            $table->index(['auto_status', 'submitted_at'], 'chat_menu_links_auto_idx');
            $table->index(['phone_key', 'auto_status'], 'chat_menu_links_phone_idx');
        });
    }

    public function down()
    {
        if (!Schema::hasTable('chat_menu_links') || !Schema::hasColumn('chat_menu_links', 'auto_status')) return;
        Schema::table('chat_menu_links', function (Blueprint $table) {
            $table->dropIndex('chat_menu_links_auto_idx');
            $table->dropIndex('chat_menu_links_phone_idx');
            $table->dropColumn(['auto_status', 'auto_reason', 'auto_attempts', 'phone_key', 'ticket_id', 'auto_at']);
        });
    }
}
