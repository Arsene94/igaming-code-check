<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('dacars_bookings', 'traffic_source_id')) {
                $table->foreignId('traffic_source_id')
                    ->nullable()
                    ->after('customer_id')
                    ->constrained('dacars_traffic_sources')
                    ->nullOnDelete();
            }
        });

        if (Schema::hasColumn('dacars_bookings', 'source')) {
            DB::table('dacars_bookings')
                ->select(['id', 'source'])
                ->whereNotNull('source')
                ->orderBy('id')
                ->chunkById(500, function ($rows) {
                    foreach ($rows as $row) {
                        $channel = trim((string) $row->source);

                        if ($channel === '') {
                            continue;
                        }

                        $channel = mb_strtolower($channel);

                        $trafficSource = DB::table('dacars_traffic_sources')
                            ->whereNull('campaign_id')
                            ->where('channel', $channel)
                            ->first();

                        if (! $trafficSource) {
                            $now = now();
                            $name = ucfirst($channel).' Legacy';

                            $trafficSourceId = DB::table('dacars_traffic_sources')->insertGetId([
                                'name' => $name,
                                'channel' => $channel,
                                'campaign_id' => null,
                                'cost' => 0,
                                'leads' => 0,
                                'conversions' => 0,
                                'start_date' => $now->toDateString(),
                                'end_date' => $now->toDateString(),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        } else {
                            $trafficSourceId = $trafficSource->id;
                        }

                        DB::table('dacars_bookings')
                            ->where('id', $row->id)
                            ->update(['traffic_source_id' => $trafficSourceId]);
                    }
                });

            Schema::table('dacars_bookings', function (Blueprint $table) {
                $table->dropColumn('source');
            });
        }
    }

    public function down(): void
    {
        Schema::table('dacars_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('dacars_bookings', 'source')) {
                $table->string('source')->nullable()->after('customer_id');
            }
        });

        if (Schema::hasColumn('dacars_bookings', 'traffic_source_id')) {
            DB::table('dacars_bookings')
                ->select(['id', 'traffic_source_id'])
                ->whereNotNull('traffic_source_id')
                ->orderBy('id')
                ->chunkById(500, function ($rows) {
                    foreach ($rows as $row) {
                        $channel = DB::table('dacars_traffic_sources')
                            ->where('id', $row->traffic_source_id)
                            ->value('channel');

                        if ($channel === null) {
                            continue;
                        }

                        DB::table('dacars_bookings')
                            ->where('id', $row->id)
                            ->update(['source' => $channel]);
                    }
                });

            Schema::table('dacars_bookings', function (Blueprint $table) {
                $table->dropConstrainedForeignId('traffic_source_id');
            });
        }
    }
};
