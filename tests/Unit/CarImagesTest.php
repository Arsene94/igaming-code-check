<?php

namespace Tests\Unit;

use App\Models\Car;
use PHPUnit\Framework\TestCase;

class CarImagesTest extends TestCase
{
    public function test_it_normalizes_json_string_payloads(): void
    {
        $car = new Car();
        $car->images = ' ["  foo.jpg  ", {"url": "bar.jpg"}, "", null] ';

        $this->assertSame(['foo.jpg', 'bar.jpg'], $car->imagesList());
        $this->assertSame(['foo.jpg', 'bar.jpg'], $car->images_array);
        $this->assertSame([
            'foo.jpg',
            'bar.jpg',
        ], json_decode($car->getRawOriginal('images'), true));
    }

    public function test_it_normalizes_plain_strings(): void
    {
        $car = new Car();
        $car->images = 'one.jpg, two.jpg;three.jpg';

        $this->assertSame(['one.jpg', 'two.jpg', 'three.jpg'], $car->images_array);
    }

    public function test_it_normalizes_array_payloads(): void
    {
        $car = new Car();
        $car->images = [
            ' alpha.jpg ',
            ['url' => 'beta.jpg'],
            ['path' => 'gamma.jpg'],
            (object) ['src' => 'delta.jpg'],
            '',
            null,
        ];

        $this->assertSame(['alpha.jpg', 'beta.jpg', 'gamma.jpg', 'delta.jpg'], $car->images_array);
    }
}
