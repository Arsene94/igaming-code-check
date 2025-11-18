<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->string('coupon_type')
                ->nullable()
                ->after('coupon_code')
                ->comment('per_day, fixed_per_day, days, from_total, percentage, code');
            $table->double('advance_payment')->nullable()->after('total_services');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->dropColumn('coupon_type');
            $table->dropColumn('advance_payment');
        });
    }
};
