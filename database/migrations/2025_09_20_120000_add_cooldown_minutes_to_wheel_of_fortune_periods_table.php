<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_wheel_of_fortune_periods', function (Blueprint $table): void {
            $table->unsignedInteger('cooldown_minutes')->nullable()->after('active_months');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_wheel_of_fortune_periods', function (Blueprint $table): void {
            $table->dropColumn('cooldown_minutes');
        });
    }
};
