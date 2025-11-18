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
        if (! Schema::hasTable('dacars_services')) {
            Schema::create('dacars_services', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->text('content')->nullable();
                $table->double('price')->default(0)->unsigned();
                $table->string('image')->nullable();
                $table->string('logo')->nullable();
                $table->string('status')->index()->default('pending');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dacars_booking_service')) {
            Schema::create('dacars_booking_service', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('booking_id');
                $table->foreignId('service_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_services');
        Schema::dropIfExists('dacars_booking_service');
    }
};
