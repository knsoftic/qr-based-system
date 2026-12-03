<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A payment account can be reserved for one merchant: that merchant's
     * payments then use only its reserved accounts, and the shared pool
     * (accounts with no merchant) never routes other payments to them.
     */
    public function up(): void
    {
        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('merchant_id')->nullable()->index()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->dropIndex(['merchant_id']);
            $table->dropColumn('merchant_id');
        });
    }
};
