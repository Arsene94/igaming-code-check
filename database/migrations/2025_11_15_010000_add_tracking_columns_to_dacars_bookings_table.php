<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('dacars_bookings', 'tracking_campaign_id')) {
                $table->string('tracking_campaign_id')->nullable()->after('traffic_source_id');
            }

            if (! Schema::hasColumn('dacars_bookings', 'tracking_click_id')) {
                $table->string('tracking_click_id')->nullable()->after('tracking_campaign_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('dacars_bookings', 'tracking_click_id')) {
                $table->dropColumn('tracking_click_id');
            }

            if (Schema::hasColumn('dacars_bookings', 'tracking_campaign_id')) {
                $table->dropColumn('tracking_campaign_id');
            }
        });
    }
};
