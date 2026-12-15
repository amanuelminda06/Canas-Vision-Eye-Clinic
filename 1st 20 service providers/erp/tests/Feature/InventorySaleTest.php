<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\InventoryItem;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Support\Money;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInventory;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Selling IMS items from the Sales screen: per-sale price adjustment,
 * stock decrement (never below zero), the paid-in-full / "Not fully paid"
 * advance rules, later settlement, and stock restoration on void.
 */
class InventorySaleTest extends TestCase
{
    use CreatesInventory;
    use CreatesPatients;
    use CreatesUsers;
    use RefreshDatabase;

    public function test_selling_an_ims_item_decrements_stock_and_snapshots_brand_and_type(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $patient = $this->createPatient();
        $item = $this->createInventoryItem(['quantity' => 5]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'false',
            'patientId' => $patient->id,
            'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 2]]),
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame(3, (int) $item->fresh()->quantity);

        $line = SaleLine::query()->firstOrFail();
        $this->assertSame($item->id, $line->inventory_item_id);
        $this->assertSame('Wide frame', $line->service_name_snapshot);
        $this->assertSame('2500.00', Money::toDecimalString($line->unit_price));
        $this->assertSame('5000.00', Money::toDecimalString($line->line_total));
        $this->assertSame('Acme', $line->inventory_brand_snapshot);
        $this->assertSame('wide', $line->inventory_type_snapshot);
        // Paid in full by default.
        $this->assertSame('5000.00', Money::toDecimalString($line->paid_amount));

        $this->assertSame($patient->id, Sale::query()->firstOrFail()->patient_id);

        $audit = AuditLog::query()->where('action', 'INVENTORY_ITEM_SOLD')->firstOrFail();
        $this->assertSame('InventoryItem', $audit->entity);
        $this->assertSame($item->id, $audit->entity_id);
        $this->assertSame(5, $audit->old_json['quantity']);
        $this->assertSame(3, $audit->new_json['quantity']);
        $this->assertSame(2, $audit->new_json['qtySold']);
    }

    public function test_the_price_can_be_adjusted_for_this_sale_only(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem(['price' => '2500.00', 'quantity' => 5]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 1, 'unitPrice' => '2000.00']]),
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $line = SaleLine::query()->firstOrFail();
        $this->assertSame('2000.00', Money::toDecimalString($line->unit_price));
        $this->assertSame('2000.00', Money::toDecimalString(Sale::query()->firstOrFail()->total));
        // The IMS price is untouched.
        $this->assertSame('2500.00', Money::toDecimalString($item->fresh()->price));
        $this->assertSame(4, (int) $item->fresh()->quantity);
    }

    public function test_a_not_fully_paid_ims_line_can_be_part_paid_then_settled_later(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem(['quantity' => 5]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'MOBILE_MONEY',
            'walkIn' => 'true',
            'lines' => json_encode([[
                'inventoryItemId' => $item->id,
                'qty' => 1,
                'notFullyPaid' => true,
                'paidAmount' => '1000.00',
            ]]),
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $sale = Sale::query()->firstOrFail();
        $line = SaleLine::query()->firstOrFail();
        $this->assertSame('1000.00', Money::toDecimalString($line->paid_amount));
        $this->assertSame(4, (int) $item->fresh()->quantity);

        // Settle the balance later through the existing line-payment endpoint.
        $this->actingAs($owner->fresh())
            ->post("/sales/{$sale->id}/lines/{$line->id}/pay", ['amount' => '1500.00'])
            ->assertRedirect();

        $line->refresh();
        $this->assertSame('2500.00', Money::toDecimalString($line->paid_amount));
        $this->assertSame(
            '0.00',
            bcsub((string) $line->line_total, (string) $line->paid_amount, 2),
        );
        $this->assertDatabaseHas('audit_logs', ['action' => 'SALE_LINE_SETTLEMENT']);
    }

    public function test_stock_cannot_go_below_zero(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem(['quantity' => 2]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 3]]),
        ])->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(2, (int) $item->fresh()->quantity);

        // Two rows for the same item are checked cumulatively.
        $this->actingAs($owner->fresh())->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([
                ['inventoryItemId' => $item->id, 'qty' => 2],
                ['inventoryItemId' => $item->id, 'qty' => 1],
            ]),
        ])->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(2, (int) $item->fresh()->quantity);
    }

    public function test_a_damaged_or_expired_item_cannot_be_sold(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $damaged = $this->createInventoryItem([
            'item_code' => 'DMG-001',
            'status' => InventoryItem::STATUS_DAMAGED,
            'status_reason' => 'Cracked arm',
        ]);
        $expired = $this->createInventoryItem([
            'name' => 'Old lens',
            'item_code' => 'EXP-001',
            'status' => InventoryItem::STATUS_EXPIRED,
            'status_reason' => 'Past expiry',
        ]);

        foreach ([$damaged, $expired] as $item) {
            $this->actingAs($owner->fresh())->post('/sales', [
                'paymentMethod' => 'CASH',
                'walkIn' => 'true',
                'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 1]]),
            ])->assertSessionHasErrors('lines');
        }

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(5, (int) $damaged->fresh()->quantity);
        $this->assertSame(5, (int) $expired->fresh()->quantity);
    }

    public function test_voiding_a_sale_restores_the_stock(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $item = $this->createInventoryItem(['quantity' => 5]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([['inventoryItemId' => $item->id, 'qty' => 2]]),
        ])->assertRedirect();
        $this->assertSame(3, (int) $item->fresh()->quantity);

        $sale = Sale::query()->firstOrFail();
        $this->actingAs($owner->fresh())
            ->post("/sales/{$sale->id}/void", ['reason' => 'Customer returned the frame'])
            ->assertRedirect('/sales');

        $this->assertSame(Sale::STATUS_VOIDED, $sale->fresh()->status);
        $this->assertSame(5, (int) $item->fresh()->quantity);

        $audit = AuditLog::query()->where('action', 'INVENTORY_STOCK_RESTORED')->firstOrFail();
        $this->assertSame($item->id, $audit->entity_id);
        $this->assertSame(3, $audit->old_json['quantity']);
        $this->assertSame(5, $audit->new_json['quantity']);
        $this->assertSame(2, $audit->new_json['qtyRestored']);
    }

    public function test_the_sale_form_offers_only_sellable_ims_items(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $this->createInventoryItem(['name' => 'Sellable frame']);
        $this->createInventoryItem([
            'name' => 'Damaged frame',
            'item_code' => 'DMG-002',
            'status' => InventoryItem::STATUS_DAMAGED,
        ]);
        $this->createInventoryItem([
            'name' => 'Sold out frame',
            'item_code' => 'OUT-002',
            'quantity' => 0,
        ]);

        $this->actingAs($owner)->get('/sales/new')
            ->assertOk()
            ->assertSee('Sellable frame')
            ->assertDontSee('Damaged frame')
            ->assertDontSee('Sold out frame');
    }

    public function test_an_unknown_ims_item_is_rejected(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)->post('/sales', [
            'paymentMethod' => 'CASH',
            'walkIn' => 'true',
            'lines' => json_encode([['inventoryItemId' => 'does-not-exist', 'qty' => 1]]),
        ])->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::query()->count());
    }
}
