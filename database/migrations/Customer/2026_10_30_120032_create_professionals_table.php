<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professionals (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professionals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id')->unique();
            $t->string('account', 20)->unique();                     // PRO0001
            $t->string('display_name', 80);
            $t->string('profession', 80);
            $t->string('category', 40)->nullable();
            $t->text('bio')->nullable();
            $t->string('phone', 20);
            $t->string('whatsapp', 20)->nullable();
            $t->string('email')->nullable();
            $t->unsignedBigInteger('county_id')->nullable();
            $t->unsignedBigInteger('town_id')->nullable();
            $t->string('area', 120)->nullable();
            $t->string('works_from', 20)->default('both');            // my_place | clients_place | both | online
            $t->decimal('rate_from', 12, 2)->nullable();
            $t->string('rate_unit', 20)->nullable();                   // job | hour | day | session
            $t->unsignedTinyInteger('years_experience')->nullable();
            $t->string('photo')->nullable();
            $t->unsignedBigInteger('tariff_id')->nullable();
            $t->string('account_status', 20)->default('pending');     // pending | active | rejected | deactivated | suspended | banned
            $t->text('comment')->nullable();                           // the team's note to the professional
            $t->timestamp('comment_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->string('approved_by')->nullable();
            $t->timestamp('status_changed_at')->nullable();
            $t->timestamps();

            $t->index('account_status');
            $t->index('category');
            $t->foreign('customer_id')->references('id')->on('customer_accounts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professionals');
    }
};
