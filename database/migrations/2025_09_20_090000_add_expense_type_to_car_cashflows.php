<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->unsignedBigInteger('car_reference_id')->nullable()->after('car_id');
        });

        DB::table('dacars_car_cashflows')->update([
            'car_reference_id' => DB::raw('car_id'),
        ]);

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropForeign(['car_id']);
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropIndex(['car_id']);
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropColumn('car_id');
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->renameColumn('car_reference_id', 'car_id');
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->foreign('car_id')->references('id')->on('dacars_cars')->cascadeOnDelete();
            $table->index('car_id');
            $table->enum('expense_type', [
                'car',
                'house',
                'parking_wash',
                'marketing',
                'company_operations',
                'salary',
                'fuel',
                'other',
            ])->nullable()->after('direction');
            $table->index('expense_type');
        });
    }

    public function down(): void
    {
        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropIndex(['expense_type']);
            $table->dropColumn('expense_type');
            $table->dropForeign(['car_id']);
        });

        if (DB::table('dacars_car_cashflows')->whereNull('car_id')->exists()) {
            throw new \RuntimeException('Nu se poate rula rollback-ul: există cheltuieli fără mașină asociată.');
        }

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->unsignedBigInteger('car_reference_id')->after('car_id');
        });

        DB::table('dacars_car_cashflows')->update([
            'car_reference_id' => DB::raw('car_id'),
        ]);

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropIndex(['car_id']);
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->dropColumn('car_id');
        });

        Schema::table('dacars_car_cashflows', function (Blueprint $table): void {
            $table->renameColumn('car_reference_id', 'car_id');
            $table->foreign('car_id')->references('id')->on('dacars_cars')->cascadeOnDelete();
            $table->index('car_id');
        });
    }
};
