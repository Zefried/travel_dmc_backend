<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoomType extends Model
{
    use HasFactory;

   
    protected $fillable = [
        'property_id',
        'name',
        'type',
        'bedroom',
        'size',
        'size_unit',
        'max_adults',
        'max_children',
        'max_occupancy',
        'description',
        'view',
        'default_bed_type',
        'default_bed_quantity',
        'status',
        'base_price',
        'on_season_rate',
        'agent_discount_type',
        'agent_discount_value',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function roomConfigurations()
    {
        return $this->hasMany(RoomConfiguration::class);
    }

    public function rooms()
    {
        return $this->hasMany(Room::class);
    }

    public function images()
    {
        return $this->morphMany(Image::class, 'imageable')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order');
    }

    /**
     * Normalize room category names to prevent spelling/case drift.
     */
    public static function normalizeCategory(?string $value): string
    {
        $clean = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $value)));
        if ($clean === '') {
            return 'Standard';
        }

        $synonyms = [
            'delux' => 'Deluxe',
            'deluxe' => 'Deluxe',
            'semi delux' => 'Semi Deluxe',
            'semi deluxe' => 'Semi Deluxe',
            'super delux' => 'Super Deluxe',
            'super deluxe' => 'Super Deluxe',
            'exec' => 'Executive',
            'executive' => 'Executive',
            'suite' => 'Suite',
            'standard' => 'Standard',
            'luxury' => 'Luxury',
            'premium' => 'Premium',
            'business' => 'Business',
        ];

        return $synonyms[$clean] ?? ucwords($clean);
    }

}