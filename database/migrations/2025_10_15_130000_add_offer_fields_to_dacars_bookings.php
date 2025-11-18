<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->boolean('deposit_waived')->default(false)->after('with_deposit');
            $table->double('offers_discount')->default(0)->after('coupon_amount');
            $table->json('applied_offers')->nullable()->after('offers_discount');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->dropColumn(['applied_offers', 'offers_discount', 'deposit_waived']);
        });
    }
};
