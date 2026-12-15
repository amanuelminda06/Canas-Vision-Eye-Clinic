<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a sale with a snapshot of the description/name and price at sale time.
 * Custom lines have service_id null.
 */
class SaleLine extends Model
{
    use HasUlids;

    protected $table = 'sale_lines';

    public $timestamps = false;

    protected $fillable = [
        'sale_id',
        'service_id',
        'inventory_item_id',
        'inventory_brand_snapshot',
        'inventory_type_snapshot',
        'service_name_snapshot',
        'qty',
        'unit_price',
        'line_total',
        'paid_amount',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id');
    }

    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
