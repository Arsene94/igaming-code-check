<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarColor;
use App\Models\CarFuel;
use App\Models\CarMake;
use App\Models\CarTransmission;
use App\Models\CarType;
use App\Models\Coupon;
use App\Models\DynamicPrice;
use App\Models\Service;
use App\Models\Tax;
use App\Policies\BookingPolicy;
use App\Policies\GenericCrudPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        Car::class           => GenericCrudPolicy::class,
        CarMake::class       => GenericCrudPolicy::class,
        CarType::class       => GenericCrudPolicy::class,
        CarTransmission::class => GenericCrudPolicy::class,
        CarFuel::class       => GenericCrudPolicy::class,
        CarCategory::class   => GenericCrudPolicy::class,
        CarColor::class      => GenericCrudPolicy::class,
        Service::class       => GenericCrudPolicy::class,
        Tax::class           => GenericCrudPolicy::class,
        Coupon::class        => GenericCrudPolicy::class,
        DynamicPrice::class  => GenericCrudPolicy::class,
        Booking::class       => BookingPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();
    }
}
