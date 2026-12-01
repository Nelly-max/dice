<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_subdivisions (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_subdivisions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('professional_id');
            $t->unsignedBigInteger('sub_division_id')->index();
            $t->timestamps();
            $t->unique(['professional_id', 'sub_division_id'], 'professional_subdivision_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_subdivisions');
    }
};
