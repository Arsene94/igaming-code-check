<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_traffic_sources', function (Blueprint $table) {
            if (! Schema::hasColumn('dacars_traffic_sources', 'campaign_id')) {
                $table->string('campaign_id')->nullable()->after('channel');
                $table->index('campaign_id', 'dacars_traffic_sources_campaign_id_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dacars_traffic_sources', function (Blueprint $table) {
            if (Schema::hasColumn('dacars_traffic_sources', 'campaign_id')) {
                $table->dropIndex('dacars_traffic_sources_campaign_id_index');
                $table->dropColumn('campaign_id');
            }
        });
    }
};
