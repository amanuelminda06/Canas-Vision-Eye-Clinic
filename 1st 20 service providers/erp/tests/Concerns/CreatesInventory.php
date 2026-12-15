<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Support\Inventory\InventoryQueries;

/**
 * Builds IMS fixtures: the seeded "Frame" category (Glasses › Frame) by
 * default, overridable per test.
 */
trait CreatesInventory
{
    protected function createInventoryItem(array $overrides = []): InventoryItem
    {
        $frame = InventoryQueries::categoryOptions()[1] ?? null;

        return InventoryItem::create(array_merge([
            'category_id' => $frame['id'] ?? InventoryCategory::query()->value('id'),
            'name' => 'Wide frame',
            'item_code' => 'WF-001',
            'brand_name' => 'Acme',
            'type_name' => 'wide',
            'price' => '2500.00',
            'quantity' => 5,
            'status' => InventoryItem::STATUS_IN_STOCK,
        ], $overrides));
    }
}
