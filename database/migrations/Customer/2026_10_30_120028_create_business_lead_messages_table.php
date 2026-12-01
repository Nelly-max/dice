<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * business_lead_messages (split from 2026_10_30_120028_create_business_leads_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('business_lead_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_lead_id')->constrained('business_leads')->cascadeOnDelete();
            $table->string('channel', 20)->default('sms');
            $table->string('phone', 20);
            $table->unsignedBigInteger('template_id')->nullable();     // hub notification_templates
            $table->text('message');
            $table->string('status', 20);                              // sent | failed
            $table->string('error')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();         // hub user
            $table->timestamps();

            $table->index(['business_lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('business_lead_messages');
    }
};
