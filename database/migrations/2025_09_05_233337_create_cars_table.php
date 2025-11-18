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
        Schema::create('dacars_car_makes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('logo')->nullable();
            $table->string('status', 30)->default('published');
            $table->timestamps();
        });

        Schema::create('dacars_car_makes_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_makes_id');
            $table->string('name')->nullable();

            $table->primary(['lang_code', 'dacars_car_makes_id'], 'dacars_car_makes_translations_primary');
        });

        Schema::create('dacars_taxes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->decimal('percentage', 8, 6)->nullable();
            $table->string('status', 30)->default('published');
            $table->smallInteger('priority')->unsigned()->default(1);
            $table->timestamps();
        });

        Schema::create('dacars_taxes_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_taxes_id');
            $table->string('name', 120);

            $table->primary(['lang_code', 'dacars_taxes_id'], 'dacars_taxes_translations_primary');
        });

        Schema::create('dacars_cars', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('content')->nullable();
            $table->text('images')->nullable();
            $table->string('license_plate', 15)->nullable();
            $table->foreignId('make_id')->index()->nullable();
            $table->string('status', 20)->default('available')->index();
            $table->unsignedInteger('year')->nullable();
            $table->unsignedInteger('mileage')->nullable();
            $table->foreignId('vehicle_type_id')->nullable()->index();
            $table->foreignId('transmission_id')->nullable();
            $table->foreignId('fuel_type_id')->nullable();
            $table->unsignedTinyInteger('number_of_seats')->nullable();
            $table->unsignedTinyInteger('number_of_doors')->nullable();
            $table->string('vin')->nullable()->index();
            $table->integer('deposit')->default(100);
            $table->integer('weight')->default(0);
            $table->integer('weight_front')->default(0);
            $table->boolean('is_partner')->default(0);
            $table->foreignId('partner_id')->nullable()->constrained('users');
            $table->integer('partner_percentage')->default(0);
            $table->timestamps();
        });

        Schema::create('dacars_cars_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_cars_id');
            $table->string('name')->nullable();
            $table->string('description')->nullable();
            $table->text('content')->nullable();

            $table->primary(['lang_code', 'dacars_cars_id'], 'dacars_cars_translations_primary');
        });

        Schema::create('dacars_car_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('image')->nullable();
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_car_types_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_types_id');
            $table->string('name')->nullable();

            $table->primary(['lang_code', 'dacars_car_types_id'], 'dacars_car_types_translations_primary');
        });

        Schema::create('dacars_car_transmissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_car_transmissions_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_transmissions_id');
            $table->string('name')->nullable();

            $table->primary(['lang_code', 'dacars_car_transmissions_id'], 'dacars_car_transmissions_translations_primary');
        });

        Schema::create('dacars_car_fuels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('icon')->nullable();
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_car_fuels_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_fuels_id');
            $table->string('name')->nullable();

            $table->primary(['lang_code', 'dacars_car_fuels_id'], 'dacars_car_fuels_translations_primary');
        });

        Schema::create('dacars_car_reviews', function (Blueprint $table): void {
            $table->id();
            $table->text('content');
            $table->double('star')->default(0);
            $table->foreignId('customer_id');
            $table->foreignId('car_id');
            $table->foreignId('booking_id')->nullable();
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('type', 60);
            $table->double('value');
            $table->tinyInteger('is_unlimited_expires')->default(0);
            $table->dateTime('expires_at')->nullable();
            $table->tinyInteger('is_unlimited')->default(1);
            $table->integer('limit')->default(0);
            $table->integer('used')->default(0);
            $table->string('limited_to_email')->nullable();
            $table->boolean('is_date_valid')->default(true);
            $table->dateTime('valid_start_date')->nullable()->default(null);
            $table->dateTime('valid_end_date')->nullable()->default(null);
            $table->timestamps();
        });

        Schema::create('dacars_car_colors', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_car_colors_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_car_colors_id');
            $table->string('name', 120)->nullable();

            $table->primary(['lang_code', 'dacars_car_colors_id'], 'dacars_car_colors_translations_primary');
        });

        Schema::create('dacars_cars_colors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dacars_car_id');
            $table->foreignId('dacars_car_color_id');
            $table->timestamps();
        });

        Schema::create('dacars_services', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('content')->nullable();
            $table->double('price')->default(0)->unsigned();
            $table->string('image')->nullable();
            $table->string('logo')->nullable();
            $table->string('status')->index()->default('pending');
            $table->timestamps();
        });

        Schema::create('dacars_booking_service', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id');
            $table->foreignId('service_id');
        });

        Schema::create('dacars_services_translations', function (Blueprint $table): void {
            $table->string('lang_code');
            $table->foreignId('dacars_services_id');
            $table->string('name')->nullable();
            $table->string('description')->nullable();
            $table->text('content')->nullable();

            $table->primary(['lang_code', 'dacars_services_id'], 'dacars_services_translations_primary');
        });

        Schema::create('dacars_car_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_id')->index();
            $table->integer('views')->default(1);
            $table->date('date')->default(now());

            $table->unique(['car_id', 'date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dacars_car_makes');
        Schema::dropIfExists('dacars_car_makes_translations');
        Schema::dropIfExists('dacars_taxes');
        Schema::dropIfExists('dacars_taxes_translations');
        Schema::dropIfExists('dacars_cars');
        Schema::dropIfExists('dacars_cars_translations');
        Schema::dropIfExists('dacars_car_types_translations');
        Schema::dropIfExists('dacars_car_transmissions');
        Schema::dropIfExists('dacars_car_transmissions_translations');
        Schema::dropIfExists('dacars_car_fuels');
        Schema::dropIfExists('dacars_car_fuels_translations');
        Schema::dropIfExists('dacars_car_reviews');
        Schema::dropIfExists('dacars_coupons');
        Schema::dropIfExists('dacars_car_colors');
        Schema::dropIfExists('dacars_car_colors_translations');
        Schema::dropIfExists('dacars_cars_colors');
        Schema::dropIfExists('dacars_services');
        Schema::dropIfExists('dacars_booking_service');
        Schema::dropIfExists('dacars_services_translations');
        Schema::dropIfExists('dacars_car_views');
    }
};
