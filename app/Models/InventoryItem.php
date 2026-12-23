<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends Model
{
    use HasUlids;

    public const STATUS_IN_STOCK = 'IN_STOCK';

    public const STATUS_DAMAGED = 'DAMAGED';

    public const STATUS_EXPIRED = 'EXPIRED';

    public const STATUSES = [
        self::STATUS_IN_STOCK,
        self::STATUS_DAMAGED,
        self::STATUS_EXPIRED,
    ];

    protected $table = 'inventory_items';

    protected $fillable = [
        'category_id',
        'name',
        'item_code',
        'brand_name',
        'type_name',
        'price',
        'quantity',
        'status',
        'status_reason',
        'status_changed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quantity' => 'integer',
            'status_changed_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    public function saleLines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'inventory_item_id');
    }

    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_IN_STOCK)->where('quantity', '>', 0);
    }

    public function isSellable(): bool
    {
        return $this->status === self::STATUS_IN_STOCK && $this->quantity > 0;
    }
}
