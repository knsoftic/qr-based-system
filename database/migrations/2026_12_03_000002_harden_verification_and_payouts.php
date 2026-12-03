<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A forwarded SMS is fingerprinted (HMAC of sender + text) so the same
        // bank message arriving twice (re-install, second forwarder) is caught
        // and can never verify a second payment.
        Schema::table('sms_messages', function (Blueprint $table) {
            $table->string('fingerprint', 64)->nullable()->index()->after('message_uuid');
            $table->unsignedBigInteger('duplicate_of_id')->nullable()->after('auto_verified');
        });

        // Which forwarder phone receives this account's SMS. A linked account
        // is verified only by SMS from its own device.
        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('sms_device_id')->nullable()->index()->after('merchant_id');
        });

        // Idempotent pay-out requests: retrying with the same Idempotency-Key
        // returns the first payout instead of creating a second one.
        Schema::table('payouts', function (Blueprint $table) {
            $table->string('idempotency_key', 128)->nullable()->after('note');
            $table->string('request_hash', 64)->nullable()->after('idempotency_key');
            $table->unique(['merchant_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropUnique(['merchant_id', 'idempotency_key']);
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });

        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->dropIndex(['sms_device_id']);
            $table->dropColumn('sms_device_id');
        });

        Schema::table('sms_messages', function (Blueprint $table) {
            $table->dropIndex(['fingerprint']);
            $table->dropColumn(['fingerprint', 'duplicate_of_id']);
        });
    }
};
