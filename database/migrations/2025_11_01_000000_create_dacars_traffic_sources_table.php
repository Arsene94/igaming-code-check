<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_traffic_sources', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('channel');
            $table->decimal('cost', 12, 2)->default(0);
            $table->unsignedInteger('leads')->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->index(['channel', 'start_date']);
            $table->index(['channel', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_traffic_sources');
    }
};
