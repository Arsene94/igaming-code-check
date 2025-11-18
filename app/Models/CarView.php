<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CarView extends Model
{
    protected $table = 'dacars_car_views';
    public $timestamps = false;

    protected $fillable = [
        'car_id',
        'views',
        'date',
    ];

    protected $casts = [
        'car_id' => 'integer',
        'views'  => 'integer',
        'date'   => 'date',
    ];

    public function car()
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    /** Increment views pentru azi (idempotent-ish). */
    public static function bumpFor(int $carId, ?Carbon $date = null): void
    {
        $date = ($date ?: Carbon::today())->toDateString();

        static::query()->updateOrCreate(
            ['car_id' => $carId, 'date' => $date],
            ['views'  => \DB::raw('views + 1')]
        );
    }
}
