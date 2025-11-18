<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicTranslationRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_car_index_returns_translated_fields_for_language_segment(): void
    {
        config(['dacars.translation_source_language' => 'ro']);

        $car = Car::create([
            'name' => 'Mașină în română',
            'description' => 'Descriere RO',
            'content' => 'Conținut RO',
            'status' => 'available',
        ]);

        CarTranslation::create([
            'dacars_cars_id' => $car->id,
            'lang_code' => 'en',
            'name' => 'Car in English',
            'description' => 'English description',
            'content' => 'English content',
        ]);

        $response = $this->getJson('/api/cars/en');

        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Car in English')
            ->assertJsonPath('data.0.description', 'English description');
    }

    public function test_car_show_falls_back_to_romanian_when_translation_missing(): void
    {
        config(['dacars.translation_source_language' => 'ro']);

        $car = Car::create([
            'name' => 'Mașină în română',
            'description' => 'Descriere RO',
            'content' => 'Conținut RO',
            'status' => 'available',
        ]);

        $response = $this->getJson(sprintf('/api/cars/%d/de', $car->id));

        $response->assertOk()
            ->assertJsonPath('data.name', 'Mașină în română')
            ->assertJsonPath('data.description', 'Descriere RO');
    }

    public function test_service_index_uses_language_segment_for_translations(): void
    {
        config(['dacars.translation_source_language' => 'ro']);

        $service = Service::create([
            'name' => 'Asigurare',
            'description' => 'Descriere serviciu',
            'content' => 'Detalii serviciu',
            'price' => 10,
            'status' => 'published',
        ]);

        ServiceTranslation::create([
            'dacars_services_id' => $service->id,
            'lang_code' => 'fr',
            'name' => 'Service en français',
            'description' => 'Description FR',
            'content' => 'Contenu FR',
        ]);

        $response = $this->getJson('/api/services/fr');

        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Service en français')
            ->assertJsonPath('data.0.description', 'Description FR');
    }
}
