<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $fillable = [
        'code', 'type', 'value', 'minimum_subtotal_piastres',
        'maximum_discount_piastres', 'usage_limit', 'usage_count',
        'starts_at', 'expires_at', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'minimum_subtotal_piastres' => 'integer',
            'maximum_discount_piastres' => 'integer',
            'usage_limit' => 'integer',
            'usage_count' => 'integer',
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isAvailable(): bool
    {
        $now = now();

        return $this->is_active
            && (! $this->starts_at || $this->starts_at->lte($now))
            && (! $this->expires_at || $this->expires_at->gte($now))
            && ($this->usage_limit === null || $this->usage_count < $this->usage_limit);
    }

    public function discountFor(int $subtotalPiastres): int
    {
        if ($subtotalPiastres < $this->minimum_subtotal_piastres) {
            return 0;
        }

        $discount = $this->type === 'percentage'
            ? intdiv($subtotalPiastres, 100) * $this->value + intdiv(($subtotalPiastres % 100) * $this->value, 100)
            : $this->value;

        if ($this->maximum_discount_piastres !== null) {
            $discount = min($discount, $this->maximum_discount_piastres);
        }

        return min($subtotalPiastres, $discount);
    }
}
