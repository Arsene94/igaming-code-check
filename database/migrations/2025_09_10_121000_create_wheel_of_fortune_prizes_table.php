<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_wheel_of_fortune_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wheel_of_fortune_id')
                ->constrained('dacars_wheel_of_fortunes')
                ->cascadeOnDelete();
            $table->string('name');
            $table->string('phone');
            $table->ipAddress('ip_address');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_wheel_of_fortune_prizes');
    }
};
