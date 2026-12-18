<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phone notifications for the mobile app.
 *
 * customer_push_tokens: each phone a customer is signed in on (its Expo push address). It goes
 * with the sign-in (personal_access_token_id), so signing out of the app stops the phone's notifications.
 *
 * customer_notifications.pushed_at: when a notification was sent to the customer's phones, so the
 * every-minute sender (notifications:push) sends each one once, whichever project created it.
 *
 * Run with: php artisan migrate:all  (this folder runs on 'customer').
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::connection('customer')->hasTable('customer_push_tokens')) {
            Schema::connection('customer')->create('customer_push_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id');
                $table->unsignedBigInteger('personal_access_token_id')->nullable();
                $table->string('token', 255)->unique();      // ExponentPushToken[…]
                $table->string('platform', 10)->nullable();  // android | ios
                $table->string('device', 120)->nullable();   // e.g. "SM-A546E"
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();

                $table->index('customer_id');
                $table->index('personal_access_token_id');
                $table->foreign('customer_id')->references('id')->on('customer_accounts')->cascadeOnDelete();
            });
        }

        if (!Schema::connection('customer')->hasColumn('customer_notifications', 'pushed_at')) {
            Schema::connection('customer')->table('customer_notifications', function (Blueprint $table) {
                $table->timestamp('pushed_at')->nullable()->after('read_at');
                $table->index(['pushed_at', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::connection('customer')->dropIfExists('customer_push_tokens');

        if (Schema::connection('customer')->hasColumn('customer_notifications', 'pushed_at')) {
            Schema::connection('customer')->table('customer_notifications', function (Blueprint $table) {
                $table->dropIndex(['pushed_at', 'created_at']);
                $table->dropColumn('pushed_at');
            });
        }
    }
};
