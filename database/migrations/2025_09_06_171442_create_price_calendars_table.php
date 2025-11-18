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
        Schema::create('price_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('dacars_car_categories')->onDelete('cascade');
            $table->string('jan')->default('0');
            $table->string('feb')->default('0');
            $table->string('mar')->default('0');
            $table->string('apr')->default('0');
            $table->string('may')->default('0');
            $table->string('jun')->default('0');
            $table->string('jul')->default('0');
            $table->string('aug')->default('0');
            $table->string('sep')->default('0');
            $table->string('oct')->default('0');
            $table->string('nov')->default('0');
            $table->string('dec')->default('0');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_calendars');
    }
};
