<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp customers who hide their number behind a username reach us only by their business-scoped user ID
 * (e.g. EG.1234567890123456). crm_customers needs a phone (and is copied to the desktop app), so these contacts get
 * their own table with the same consent columns, and a campaign delivery may target one of them instead of a customer.
 */
class CreateCrmWhatsappUserContacts extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('crm_whatsapp_user_contacts')) {
            Schema::create('crm_whatsapp_user_contacts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('user_id', 140)->unique();
                $table->string('name', 100)->nullable();
                // Set once the same person writes from a visible number: the phone customer then receives campaigns.
                $table->unsignedBigInteger('customer_id')->nullable()->index();
                $table->boolean('service_consent')->default(false);
                $table->boolean('marketing_consent')->default(false);
                $table->timestamp('service_consented_at')->nullable();
                $table->timestamp('marketing_consented_at')->nullable();
                $table->string('service_consent_evidence', 500)->nullable();
                $table->string('marketing_consent_evidence', 500)->nullable();
                $table->unsignedBigInteger('service_consented_by')->nullable();
                $table->unsignedBigInteger('marketing_consented_by')->nullable();
                $table->timestamp('opted_out_at')->nullable();
                $table->timestamp('first_seen_at');
                $table->timestamp('last_seen_at');
                $table->timestamps();
            });
        }
        // Campaigns are sent by the central server (MySQL) only.
        if (Schema::hasTable('crm_whatsapp_deliveries') && !Schema::hasColumn('crm_whatsapp_deliveries', 'user_contact_id')
            && DB::connection()->getDriverName() === 'mysql') {
            Schema::table('crm_whatsapp_deliveries', function (Blueprint $table) {
                $table->unsignedBigInteger('user_contact_id')->nullable()->after('customer_id')->index();
                $table->unique(['campaign_id', 'user_contact_id'], 'crm_wa_campaign_user_contact');
            });
            DB::statement('ALTER TABLE crm_whatsapp_deliveries MODIFY customer_id BIGINT UNSIGNED NULL');
        }
    }

    public function down()
    {
        if (Schema::hasTable('crm_whatsapp_deliveries') && Schema::hasColumn('crm_whatsapp_deliveries', 'user_contact_id')) {
            DB::table('crm_whatsapp_deliveries')->whereNull('customer_id')->delete();
            DB::statement('ALTER TABLE crm_whatsapp_deliveries MODIFY customer_id BIGINT UNSIGNED NOT NULL');
            Schema::table('crm_whatsapp_deliveries', function (Blueprint $table) {
                $table->dropUnique('crm_wa_campaign_user_contact');
                $table->dropIndex(['user_contact_id']);
                $table->dropColumn('user_contact_id');
            });
        }
        Schema::dropIfExists('crm_whatsapp_user_contacts');
    }
}
