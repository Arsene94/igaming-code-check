<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_expense_recurrences', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 50);
            $table->text('description')->nullable();
            $table->decimal('amount', 10, 2);
            $table->foreignId('car_id')->nullable()->constrained('dacars_cars')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_month');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('last_generated_period')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('type');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_expense_recurrences');
    }
};
