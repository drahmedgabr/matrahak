<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'customer_name', 'phone', 'email', 'city', 'address',
        'address_details', 'customer_notes', 'subtotal_piastres',
        'shipping_piastres', 'total_piastres', 'status', 'payment_method',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_piastres' => 'integer',
            'shipping_piastres' => 'integer',
            'total_piastres' => 'integer',
        ];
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
