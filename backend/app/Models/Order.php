<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id', 'order_number', 'customer_name', 'phone', 'email', 'city', 'shipping_zone_id', 'shipping_governorate', 'shipping_area', 'coupon_id', 'coupon_code', 'discount_piastres', 'address',
        'address_details', 'customer_notes', 'subtotal_piastres',
        'shipping_piastres', 'total_piastres', 'status', 'payment_method',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_piastres' => 'integer',
            'shipping_piastres' => 'integer',
            'discount_piastres' => 'integer',
            'total_piastres' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest();
    }
}
