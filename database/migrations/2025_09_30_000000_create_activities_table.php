<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_id')->constrained('dacars_cars')->cascadeOnUpdate()->cascadeOnDelete();
            $table->date('performed_at');
            $table->string('type', 32);
            $table->unsignedSmallInteger('amount')->default(25);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['performed_at', 'car_id']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_activities');
    }
};
