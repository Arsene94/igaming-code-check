<?php

namespace Tests\Feature\Concerns;

use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarFuel;
use App\Models\CarTransmission;
use App\Models\Price;
use App\Models\Service;

trait CreatesBookingTestFixtures
{
    /**
     * Seed a car with pricing and a pair of ancillary services so booking
     * endpoints can resolve validation and totals.
     *
     * @return array{car: Car, category: CarCategory, fuel: CarFuel, transmission: CarTransmission, services: Service[]}
     */
    protected function createCarWithPricing(float $dailyPrice = 36.0, array $servicePrices = [6.0, 4.0]): array
    {
        $category = CarCategory::create([
            'name' => 'Family',
            'status' => 'published',
            'is_default' => true,
        ]);

        $fuel = CarFuel::create([
            'name' => 'Benzină',
            'status' => 'published',
        ]);

        $transmission = CarTransmission::create([
            'name' => 'Automată',
            'status' => 'published',
        ]);

        $car = Car::create([
            'name' => 'Dacia Jogger Expression',
            'status' => 'available',
            'license_plate' => 'IF-12-DAC',
            'fuel_type_id' => $fuel->id,
            'transmission_id' => $transmission->id,
            'deposit' => 400,
            'images' => json_encode(['cars/gallery/jogger.webp']),
        ]);

        $car->categories()->attach($category->id);

        Price::create([
            'category_id' => $category->id,
            'days' => 0,
            'days_end' => 365,
            'price' => $dailyPrice,
        ]);

        $services = [];
        foreach ($servicePrices as $index => $price) {
            $services[] = Service::create([
                'name' => 'Service ' . ($index + 1),
                'price' => $price,
                'status' => 'published',
            ]);
        }

        return [
            'car' => $car,
            'category' => $category,
            'fuel' => $fuel,
            'transmission' => $transmission,
            'services' => $services,
        ];
    }
}
