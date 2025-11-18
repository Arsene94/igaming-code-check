<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->double('total_before_wheel_prize')->nullable()->after('total');
            $table->double('wheel_prize_discount')->default(0)->after('total_before_wheel_prize');
            $table->foreignId('wheel_of_fortune_prize_id')
                ->nullable()
                ->after('coupon_type')
                ->constrained('dacars_wheel_of_fortune_prizes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wheel_of_fortune_prize_id');
            $table->dropColumn(['wheel_prize_discount', 'total_before_wheel_prize']);
        });
    }
};
