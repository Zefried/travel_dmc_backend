<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proposal extends Model
{
    protected $fillable = [
        'user_id',
        'reference_code',
        'title',
        'customer_name',
        'customer_type',
        'estimated_booking_date',
        'flights_booked',
        'markup_type',
        'markup_value',
        'start_date',
        'end_date',
        'adults',
        'children',
        'total_nights',
        'net_price',
        'gross_price',
        'total_price',
        'per_adult_price',
        'payload',
        'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'estimated_booking_date' => 'date',
        'flights_booked' => 'boolean',
        'markup_value' => 'decimal:2',
        'net_price' => 'decimal:2',
        'gross_price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'per_adult_price' => 'decimal:2',
        'payload' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function bookings()
    {
        return $this->hasMany(ProposalBooking::class);
    }
}
