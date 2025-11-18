<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarReview extends Model
{
    protected $table = 'dacars_car_reviews';

    protected $fillable = [
        'content','star','customer_id','car_id','booking_id','status',
    ];

    protected $casts = [
        'star' => 'float',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id'); // dacars_customers
    }

    public function car()
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function isApproved(): bool
    {
        return $this->status === 'published' || $this->status === 'approved';
    }
}
