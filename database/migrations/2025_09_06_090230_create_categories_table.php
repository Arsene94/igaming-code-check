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
        Schema::create('dacars_car_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->default('')->nullable(false);
            $table->foreignId('parent_id')->default(0);
            $table->string('description', 400)->nullable();
            $table->string('status', 60)->default('published')->nullable(false);
            $table->string('icon', 60)->nullable();
            $table->tinyInteger('order')->default(0)->nullable(false);
            $table->unsignedTinyInteger('is_featured')->default(0)->nullable(false);
            $table->unsignedTinyInteger('is_default')->default(0)->nullable(false);
            $table->timestamps();
        });

        Schema::create('dacars_cars_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dacars_car_category_id')->nullable()->index();
            $table->foreignId('dacars_car_id')->nullable()->index();
        });

        Schema::create('dacars_car_categories_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_categories_id');
            $table->string('name')->nullable();
            $table->string('description')->nullable();
            $table->text('content')->nullable();

            $table->primary(['lang_code', 'dacars_car_categories_id'], 'dacars_car_categories_translations_primary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_car_categories');
        Schema::dropIfExists('dacars_cars_categories');
        Schema::dropIfExists('dacars_car_categories_translations');
    }
};
