<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_service_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_id')->nullable()->constrained('dacars_cars')->nullOnDelete();
            $table->string('mechanic_name', 255);
            $table->dateTime('serviced_at');
            $table->unsignedInteger('odometer_km')->nullable();
            $table->string('oil_type', 120)->nullable();
            $table->text('work_performed')->nullable();
            $table->text('observations')->nullable();
            $table->timestamps();

            $table->index('car_id');
            $table->index('serviced_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_service_reports');
    }
};
