<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-in tokens for the mobile app (Laravel Sanctum), kept in the customer database next to
 * customer_accounts. Run with: php artisan migrate:all  (this folder runs on 'customer').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('customer')->hasTable('personal_access_tokens')) {
            return;
        }

        Schema::connection('customer')->create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');                       // the phone, e.g. "Brian's iPhone (ios)"
            $table->string('token', 64)->unique();      // sha256 of the secret, never the secret
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('personal_access_tokens');
    }
};
