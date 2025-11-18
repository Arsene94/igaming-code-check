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
        Schema::table('dacars_cars', function (Blueprint $table): void {
            $table->date('itp_expires_at')->nullable()->after('partner_percentage');
            $table->date('rovinieta_expires_at')->nullable()->after('itp_expires_at');
            $table->date('insurance_expires_at')->nullable()->after('rovinieta_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dacars_cars', function (Blueprint $table): void {
            $table->dropColumn([
                'itp_expires_at',
                'rovinieta_expires_at',
                'insurance_expires_at',
            ]);
        });
    }
};
