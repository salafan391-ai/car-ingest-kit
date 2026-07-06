<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Car extends Model
{
    protected $fillable = [
        'car_id', 'vin', 'title', 'year', 'make', 'model',
        'price', 'price_krw', 'mileage', 'fuel', 'color', 'mission',
        'images', 'inspection_image', 'markers',
        'auction_date', 'auction_name',
    ];

    protected $casts = [
        'images'    => 'array',   // <img src> straight from the array — public, no key
        'markers'   => 'array',   // per-panel inspection: {panel: {status, code}}
        'year'      => 'integer',
        'price'     => 'integer',
        'price_krw' => 'integer',
        'mileage'   => 'integer',
    ];
}
