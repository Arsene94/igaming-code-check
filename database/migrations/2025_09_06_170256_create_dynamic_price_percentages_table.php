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
        Schema::create('dacars_dynamic_price_percentage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dynamic_price_id')->nullable();
            $table->integer('percentage_start')->nullable();
            $table->integer('percentage_end')->nullable();
            $table->integer('percentage_amount')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_dynamic_price_percentage');
    }
};
