<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table): void {
            $table->dateTime('extension_base_end_date')->nullable()->after('rental_end_date');
            $table->dateTime('extension_end_date')->nullable()->after('extension_base_end_date');
            $table->unsignedInteger('extension_days')->nullable()->after('extension_end_date');
            $table->decimal('extension_price_per_day', 10, 2)->nullable()->after('extension_days');
            $table->decimal('extension_total', 10, 2)->nullable()->after('extension_price_per_day');
            $table->boolean('extension_paid')->default(false)->after('extension_total');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table): void {
            $table->dropColumn([
                'extension_base_end_date',
                'extension_end_date',
                'extension_days',
                'extension_price_per_day',
                'extension_total',
                'extension_paid',
            ]);
        });
    }
};
