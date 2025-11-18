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
        Schema::table('dacars_wheel_of_fortune_periods', function (Blueprint $table): void {
            $table->json('active_months')->nullable()->after('active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dacars_wheel_of_fortune_periods', function (Blueprint $table): void {
            $table->dropColumn('active_months');
        });
    }
};
