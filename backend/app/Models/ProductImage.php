<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    protected $fillable = ['product_id', 'path', 'storage_disk', 'alt_text', 'sort_order', 'is_primary'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    public function getUrlAttribute(): string
    {
        if (! $this->storage_disk) {
            return $this->path;
        }

        $disk = Storage::disk($this->storage_disk);

        if ($this->storage_disk === config('wasabi.disk', 'wasabi')) {
            return $disk->temporaryUrl(
                $this->path,
                now()->addMinutes(config('wasabi.url_expiration_minutes', 240)),
            );
        }

        return $disk->url($this->path);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
