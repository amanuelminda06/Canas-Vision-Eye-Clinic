<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InventoryBrand;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryType;
use App\Models\Sale;
use App\Support\Inventory\InventoryQueries;
use App\Support\Money;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInventory;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * The IMS module itself: registering/editing items, the editable
 * brand/type/category lists, damage/expiry status and the audit trail.
 * Analytics live here too (owner-only aggregation).
 */
class InventoryTest extends TestCase
{
    use CreatesInventory;
    use CreatesUsers;
    use RefreshDatabase;

    /** @return array<string, string> */
    private function frameCategoryId(): string
    {
        return InventoryQueries::categoryOptions()[1]['id'];
    }

    /** @return array<string, mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'categoryId' => $this->frameCategoryId(),
            'name' => 'Wide frame',
            'itemCode' => 'WF-001',
            'brandName' => 'Acme',
            'typeName' => 'wide',
            'price' => '2500.00',
            'quantity' => '5',
        ], $overrides);
    }

    public function test_default_categories_are_glasses_frame_lens_and_equipment(): void
    {
        $paths = array_column(InventoryQueries::categoryOptions(), 'path');

        $this->assertSame(['Glasses', 'Glasses › Frame', 'Glasses › Lens', 'Equipment'], $paths);
    }

    public function test_registering_an_item_with_a_typed_new_brand_and_type_adds_them_to_the_lists(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->post('/inventory', $this->validPayload())
            ->assertRedirect('/inventory');

        $item = InventoryItem::query()->firstOrFail();
        $this->assertSame('Wide frame', $item->name);
        $this->assertSame('WF-001', $item->item_code);
        $this->assertSame('Acme', $item->brand_name);
        $this->assertSame('wide', $item->type_name);
        $this->assertSame('2500.00', Money::toDecimalString($item->price));
        $this->assertSame(5, (int) $item->quantity);
        $this->assertSame(InventoryItem::STATUS_IN_STOCK, $item->status);

        $this->assertDatabaseHas('inventory_brands', ['name' => 'Acme']);
        $this->assertDatabaseHas('inventory_types', ['name' => 'wide']);

        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'InventoryItem',
            'entity_id' => $item->id,
            'action' => 'INVENTORY_ITEM_CREATED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'InventoryBrand',
            'action' => 'INVENTORY_BRAND_CREATED',
        ]);
    }

    public function test_an_item_id_must_be_unique(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $this->createInventoryItem();

        $this->actingAs($owner)
            ->post('/inventory', $this->validPayload(['name' => 'Other frame']))
            ->assertSessionHasErrors('itemCode');

        $this->assertSame(1, InventoryItem::query()->count());
    }

    public function test_the_category_must_exist_and_brand_and_type_are_required(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->post('/inventory', $this->validPayload(['categoryId' => 'nope']))
            ->assertSessionHasErrors('categoryId');

        $this->actingAs($owner->fresh())
            ->post('/inventory', $this->validPayload(['brandName' => '  ', 'typeName' => '']))
            ->assertSessionHasErrors(['brandName', 'typeName']);

        $this->assertSame(0, InventoryItem::query()->count());
    }

    public function test_editing_price_brand_type_and_quantity_is_audited(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem();

        $this->actingAs($owner)
            ->post("/inventory/{$item->id}", $this->validPayload([
                'price' => '2600.00',
                'brandName' => 'OptiCo',
                'typeName' => 'round',
                'quantity' => '7',
            ]))
            ->assertRedirect('/inventory');

        $item->refresh();
        $this->assertSame('2600.00', Money::toDecimalString($item->price));
        $this->assertSame('OptiCo', $item->brand_name);
        $this->assertSame('round', $item->type_name);
        $this->assertSame(7, (int) $item->quantity);

        $audit = AuditLog::query()
            ->where('entity', 'InventoryItem')
            ->where('entity_id', $item->id)
            ->where('action', 'INVENTORY_ITEM_UPDATED')
            ->firstOrFail();
        $this->assertSame('2500.00', $audit->old_json['price']);
        $this->assertSame('2600.00', $audit->new_json['price']);
        $this->assertSame('Acme', $audit->old_json['brandName']);
        $this->assertSame('OptiCo', $audit->new_json['brandName']);
    }

    public function test_damage_and_expiry_require_a_reason_and_are_audited(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem();

        $this->actingAs($owner)
            ->post("/inventory/{$item->id}/status", ['status' => 'DAMAGED', 'reason' => '  '])
            ->assertSessionHasErrors('reason');
        $this->assertSame(InventoryItem::STATUS_IN_STOCK, $item->fresh()->status);

        $this->actingAs($owner->fresh())
            ->post("/inventory/{$item->id}/status", ['status' => 'EXPIRED', 'reason' => 'Past the printed expiry date'])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame(InventoryItem::STATUS_EXPIRED, $item->status);
        $this->assertSame('Past the printed expiry date', $item->status_reason);
        $this->assertNotNull($item->status_changed_at);

        $audit = AuditLog::query()->where('action', 'INVENTORY_STATUS_CHANGED')->firstOrFail();
        $this->assertSame('IN_STOCK', $audit->old_json['status']);
        $this->assertSame('EXPIRED', $audit->new_json['status']);
        $this->assertSame('Past the printed expiry date', $audit->new_json['statusReason']);
    }

    public function test_renaming_a_brand_or_type_keeps_the_value_on_existing_items(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem();
        $brand = InventoryBrand::create(['name' => 'Acme']);
        $type = InventoryType::create(['name' => 'wide']);

        $this->actingAs($owner)
            ->post("/inventory/lists/brands/{$brand->id}", ['name' => 'Acme Optics'])
            ->assertRedirect();
        $this->actingAs($owner->fresh())
            ->post("/inventory/lists/types/{$type->id}", ['name' => 'extra wide'])
            ->assertRedirect();

        $this->assertSame('Acme Optics', $brand->fresh()->name);
        $this->assertSame('extra wide', $type->fresh()->name);
        // Existing items keep the value they were registered with.
        $this->assertSame('Acme', $item->fresh()->brand_name);
        $this->assertSame('wide', $item->fresh()->type_name);

        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'InventoryBrand',
            'entity_id' => $brand->id,
            'action' => 'INVENTORY_BRAND_RENAMED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'InventoryType',
            'entity_id' => $type->id,
            'action' => 'INVENTORY_TYPE_RENAMED',
        ]);
    }

    public function test_a_category_added_by_the_owner_needs_no_code_change(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $glassesId = InventoryQueries::categoryOptions()[0]['id'];

        $this->actingAs($owner)
            ->post('/inventory/lists/categories', ['name' => 'Sunglasses', 'parentId' => $glassesId])
            ->assertRedirect();

        $category = InventoryCategory::query()->where('name', 'Sunglasses')->firstOrFail();
        $this->assertSame($glassesId, $category->parent_id);
        $this->assertContains('Glasses › Sunglasses', array_column(InventoryQueries::categoryOptions(), 'path'));

        $this->assertDatabaseHas('audit_logs', [
            'entity' => 'InventoryCategory',
            'entity_id' => $category->id,
            'action' => 'INVENTORY_CATEGORY_CREATED',
        ]);

        // And an item can be registered under it straight away.
        $this->actingAs($owner->fresh())
            ->post('/inventory', $this->validPayload(['categoryId' => $category->id]))
            ->assertRedirect('/inventory');
        $this->assertSame($category->id, InventoryItem::query()->firstOrFail()->category_id);
    }

    public function test_access_rules(): void
    {
        $reception = $this->createUser(['role' => Roles::RECEPTION]);
        $staff = $this->createUser(['role' => Roles::STAFF]);
        $item = $this->createInventoryItem();

        // RECEPTION registers and edits items…
        $this->actingAs($reception)->get('/inventory')->assertOk();
        $this->actingAs($reception->fresh())->get('/inventory/new')->assertOk();
        $this->actingAs($reception->fresh())
            ->post('/inventory', $this->validPayload(['itemCode' => 'RF-002']))
            ->assertRedirect('/inventory');
        $this->actingAs($reception->fresh())
            ->post("/inventory/{$item->id}/status", ['status' => 'DAMAGED', 'reason' => 'Cracked arm'])
            ->assertRedirect();

        // …but analytics and list management are OWNER-only.
        $this->actingAs($reception->fresh())->get('/inventory/analytics')->assertRedirect('/403');
        $this->actingAs($reception->fresh())->get('/inventory/lists')->assertRedirect('/403');
        $this->actingAs($reception->fresh())->post('/inventory/lists/brands', ['name' => 'Nope'])->assertForbidden();

        // STAFF reaches nothing in IMS.
        $this->actingAs($staff)->get('/inventory')->assertRedirect('/403');
        $this->actingAs($staff->fresh())->post('/inventory', $this->validPayload())->assertForbidden();
    }

    public function test_the_ims_pages_carry_the_full_module_name(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $this->createInventoryItem();

        $this->actingAs($owner)->get('/inventory')
            ->assertOk()
            ->assertSee('Inventory Management System (IMS)')
            ->assertSee('Wide frame', false);
    }

    public function test_analytics_count_only_confirmed_sales_most_sold_first(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $wide = $this->createInventoryItem(['quantity' => 20]);
        $round = $this->createInventoryItem([
            'name' => 'Round frame',
            'item_code' => 'RF-001',
            'brand_name' => 'OptiCo',
            'type_name' => 'round',
            'price' => '1000.00',
            'quantity' => 20,
        ]);

        $sell = function (InventoryItem $item, int $qty, ?string $price = null) use ($owner): void {
            $line = ['inventoryItemId' => $item->id, 'qty' => $qty];
            if ($price !== null) {
                $line['unitPrice'] = $price;
            }
            $this->actingAs($owner->fresh())->post('/sales', [
                'paymentMethod' => 'CASH',
                'walkIn' => 'true',
                'lines' => json_encode([$line]),
            ])->assertRedirect();
        };

        $sell($wide, 3);
        $sell($round, 2, '900.00');
        $sell($wide, 1);

        // A voided sale must not count.
        $sell($round, 4);
        $voided = Sale::query()->latest('sale_date')->firstOrFail();
        $this->actingAs($owner->fresh())
            ->post("/sales/{$voided->id}/void", ['reason' => 'Wrong amount charged'])
            ->assertRedirect();

        $analytics = InventoryQueries::analytics(...array_values(InventoryQueries::defaultRange()));

        $this->assertSame('wide', $analytics['byType'][0]['key']);
        $this->assertSame(4, $analytics['byType'][0]['items']);
        $this->assertSame('10000.00', $analytics['byType'][0]['total']);
        $this->assertSame('round', $analytics['byType'][1]['key']);
        $this->assertSame(2, $analytics['byType'][1]['items']);
        $this->assertSame('1800.00', $analytics['byType'][1]['total']);

        $this->assertSame('Acme', $analytics['byBrand'][0]['key']);
        $this->assertSame(4, $analytics['byBrand'][0]['items']);
        $this->assertSame('OptiCo', $analytics['byBrand'][1]['key']);
        $this->assertSame('1800.00', $analytics['byBrand'][1]['total']);

        // The page (default range = this month) shows the same figures.
        $this->actingAs($owner->fresh())->get('/inventory/analytics')
            ->assertOk()
            ->assertSee('ETB 10,000.00')
            ->assertSee('ETB 1,800.00');
    }

    public function test_analytics_respects_the_date_range_filter(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem(['quantity' => 10]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 2]]),
        ])->assertRedirect();

        $sale = Sale::query()->firstOrFail();
        $sale->forceFill(['sale_date' => now()->subMonths(2)])->save();

        // Default (this month) excludes it…
        $this->actingAs($owner->fresh())->get('/inventory/analytics')
            ->assertOk()
            ->assertDontSee('ETB 5,000.00');

        // …while an explicit range covering it includes it.
        $from = now()->subMonths(3)->format('Y-m-01');
        $to = now()->format('Y-m-d');
        $this->actingAs($owner->fresh())->get("/inventory/analytics?from={$from}&to={$to}")
            ->assertOk()
            ->assertSee('ETB 5,000.00');
    }
}
