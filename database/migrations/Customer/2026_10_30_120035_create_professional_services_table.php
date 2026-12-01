<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * professional_services (split from 2026_10_30_120030_create_professionals_tables.php, one table per migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('customer')->create('professional_services', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('professional_id')->index();
            $t->string('name', 120);
            $t->string('description', 500)->nullable();
            $t->decimal('price', 12, 2)->nullable();
            $t->unsignedInteger('duration_minutes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('professional_services');
    }
};
