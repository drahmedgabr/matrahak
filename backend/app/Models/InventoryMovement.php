<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    protected $fillable = [
        'product_variant_id', 'quantity_change', 'reason',
        'reference_type', 'reference_id', 'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity_change' => 'integer',
            'reference_id' => 'integer',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
