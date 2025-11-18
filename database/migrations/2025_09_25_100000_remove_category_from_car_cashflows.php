<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('dacars_car_cashflows', 'category')) {
            Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
                $table->dropColumn('category');
            });
        }
    }

    public function down(): void
    {
        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->string('category', 80)->nullable()->after('expense_type');
        });
    }
};
