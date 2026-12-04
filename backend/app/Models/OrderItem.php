<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'product_variant_id', 'product_name', 'variant_sku',
        'variant_attributes', 'quantity', 'unit_price_piastres',
        'line_total_piastres',
    ];

    protected function casts(): array
    {
        return [
            'variant_attributes' => 'array',
            'quantity' => 'integer',
            'unit_price_piastres' => 'integer',
            'line_total_piastres' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
