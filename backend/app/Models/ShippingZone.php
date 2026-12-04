<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingZone extends Model
{
    protected $fillable = [
        'governorate', 'area', 'fee_piastres',
        'free_shipping_threshold_piastres', 'estimated_days',
        'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'fee_piastres' => 'integer',
            'free_shipping_threshold_piastres' => 'integer',
            'estimated_days' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function feeFor(int $subtotalPiastres): int
    {
        $threshold = $this->free_shipping_threshold_piastres;

        return $threshold !== null && $subtotalPiastres >= $threshold
            ? 0
            : $this->fee_piastres;
    }
}
