<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('dacars_cars', 'acquisition_cost')) {
            return;
        }

        Schema::table('dacars_cars', function (Blueprint $table): void {
            $table->decimal('acquisition_cost', 12, 2)->nullable()->after('deposit');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('dacars_cars', 'acquisition_cost')) {
            return;
        }

        Schema::table('dacars_cars', function (Blueprint $table): void {
            $table->dropColumn('acquisition_cost');
        });
    }
};
