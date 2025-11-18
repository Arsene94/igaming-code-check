<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('dacars_bookings', 'source')) {
                $table->string('source')->nullable()->after('customer_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('dacars_bookings', 'source')) {
                $table->dropColumn('source');
            }
        });
    }
};
