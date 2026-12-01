<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_jobs (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();                     // JOB-7F3K2Q
            $t->unsignedBigInteger('professional_id')->index();
            $t->unsignedBigInteger('service_id')->nullable();
            $t->string('service_name', 120)->nullable();
            $t->unsignedBigInteger('customer_id')->nullable()->index();
            $t->string('customer_name', 80);
            $t->string('customer_phone', 20);
            $t->dateTime('wanted_at')->nullable();
            $t->string('location', 255)->nullable();
            $t->text('note')->nullable();
            $t->decimal('price', 12, 2)->nullable();
            $t->string('status', 20)->default('new');                  // new | accepted | declined | done | cancelled
            $t->string('source', 20)->nullable();                      // where the booking came from (?via=tiktok …)
            $t->string('reply', 500)->nullable();                      // the professional's message to the customer
            $t->timestamp('responded_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['professional_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_jobs');
    }
};
