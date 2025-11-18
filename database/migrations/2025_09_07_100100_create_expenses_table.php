<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recurrence_id')->nullable()->constrained('dacars_expense_recurrences')->cascadeOnDelete();
            $table->foreignId('car_id')->nullable()->constrained('dacars_cars')->nullOnDelete();
            $table->string('type', 50);
            $table->text('description')->nullable();
            $table->decimal('amount', 10, 2);
            $table->date('spent_at');
            $table->boolean('is_recurring')->default(false);
            $table->timestamps();

            $table->index('type');
            $table->index('is_recurring');
            $table->index(['recurrence_id', 'spent_at']);
            $table->unique(['recurrence_id', 'spent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_expenses');
    }
};
