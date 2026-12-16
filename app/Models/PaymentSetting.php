<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSetting extends Model
{
    protected $fillable = [
        'partial_payment_enabled',
        'partial_payment_percent',
    ];

    protected $casts = [
        'partial_payment_enabled' => 'boolean',
        'partial_payment_percent' => 'decimal:2',
    ];

    public static function current(): self
    {
        return self::first() ?? self::create([
            'partial_payment_enabled' => true,
            'partial_payment_percent' => 30.00,
        ]);
    }
}
