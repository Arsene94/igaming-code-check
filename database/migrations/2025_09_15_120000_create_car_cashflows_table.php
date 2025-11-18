<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dacars_car_cashflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_id')->constrained('dacars_cars')->cascadeOnDelete();
            $table->enum('direction', ['income', 'expense']);
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->enum('payment_method', ['cash', 'card', 'cash_card']);
            $table->decimal('cash_amount', 10, 2)->default(0);
            $table->decimal('card_amount', 10, 2)->default(0);
            $table->decimal('total_amount', 10, 2);
            $table->dateTime('occurred_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('car_id');
            $table->index('direction');
            $table->index('payment_method');
            $table->index('occurred_on');
            $table->index('created_by');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dacars_car_cashflows');
    }
};
