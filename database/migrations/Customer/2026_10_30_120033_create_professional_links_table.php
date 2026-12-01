<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_links (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('professional_id')->index();
            $t->string('platform', 20);                                // tiktok | instagram | facebook | youtube | x | linkedin | website
            $t->string('url', 500);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_links');
    }
};
