<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_traffic_daily_performance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('traffic_source_id')->constrained('dacars_traffic_sources');
            $table->date('date');
            $table->decimal('spend', 12, 2)->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->decimal('cpl', 12, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['traffic_source_id', 'date'], 'dacars_traffic_daily_performance_source_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_traffic_daily_performance');
    }
};
