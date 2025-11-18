<?php

namespace Database\Factories;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    protected $model = Offer::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->sentence(3);
        $offerType = $this->faker->randomElement(Offer::OFFER_TYPES);
        $offerValue = match ($offerType) {
            Offer::TYPE_PERCENTAGE_DISCOUNT => (string) $this->faker->numberBetween(5, 30),
            Offer::TYPE_FIXED_DISCOUNT => $this->faker->numberBetween(30, 200).' lei',
            Offer::TYPE_FREE_DAY_BONUS => $this->faker->numberBetween(1, 3).' zi',
            Offer::TYPE_FREE_SERVICE_UPGRADE => $this->faker->randomElement(['SUV Premium', 'Asigurare completă']),
            Offer::TYPE_DEPOSIT_WAIVER => null,
        };

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(6),
            'description' => $this->faker->paragraph(),
            'discount_label' => $this->faker->randomElement(['Economisești 10%', 'Reducere weekend', null]),
            'offer_type' => $offerType,
            'offer_value' => $offerValue,
            'benefits' => [
                $this->faker->sentence(4),
                $this->faker->sentence(4),
            ],
            'features' => [
                $this->faker->sentence(4),
                $this->faker->sentence(4),
            ],
            'icon' => $this->faker->randomElement(['gift', 'calendar', 'star']),
            'background_class' => 'bg-'.$this->faker->safeColorName(),
            'text_class' => 'text-'.$this->faker->safeColorName(),
            'primary_cta_label' => 'Rezervă acum',
            'primary_cta_url' => '/checkout',
            'status' => Offer::STATUS_DRAFT,
            'starts_at' => $this->faker->dateTimeBetween('-5 days', '+5 days'),
            'ends_at' => $this->faker->dateTimeBetween('+6 days', '+30 days'),
        ];
    }

    public function published(): self
    {
        return $this->state(function (array $attributes) {
            return [
                'status' => Offer::STATUS_PUBLISHED,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonth(),
            ];
        });
    }

    public function scheduled(): self
    {
        return $this->state(function (array $attributes) {
            return [
                'status' => Offer::STATUS_SCHEDULED,
                'starts_at' => now()->addDays(3),
                'ends_at' => now()->addMonth(),
            ];
        });
    }
}
