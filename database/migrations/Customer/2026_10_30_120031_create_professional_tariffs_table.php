<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_tariffs (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_tariffs', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 80);
            $t->decimal('amount', 12, 2);
            $t->string('billing_cycle', 20)->default('monthly');   // monthly | quarterly | yearly
            $t->unsignedInteger('max_services')->nullable();         // null = no limit
            $t->boolean('featured')->default(false);                  // shown first in the directory
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_tariffs');
    }
};
