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
        Schema::create('dacars_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_number')->unique()->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->integer('customer_age')->nullable()->unsigned();
            $table->foreignId('customer_id')->nullable()->constrained('dacars_customers');
            $table->foreignId('car_id');
            $table->string('car_image')->nullable();
            $table->string('car_name');
            $table->dateTime('rental_start_date');
            $table->dateTime('rental_end_date');
            $table->double('total');
            $table->double('sub_total');
            $table->double('total_services')->default(0);
            $table->double('price_per_day');
            $table->boolean('with_deposit')->default(false);
            $table->double('coupon_amount')->default(0);
            $table->string('coupon_code')->nullable();
            $table->double('tax_amount')->default(0);
            $table->string('currency_id')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_bookings');
    }
};
