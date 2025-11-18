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
        Schema::create('dacars_wheel_of_fortune_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('dacars_wheel_of_fortunes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('period_id')
                ->constrained('dacars_wheel_of_fortune_periods')
                ->cascadeOnDelete();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('color', 30);
            $table->decimal('probability', 5, 2)->default(0);
            $table->string('type', 60);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_wheel_of_fortunes');
        Schema::dropIfExists('dacars_wheel_of_fortune_periods');
    }
};
