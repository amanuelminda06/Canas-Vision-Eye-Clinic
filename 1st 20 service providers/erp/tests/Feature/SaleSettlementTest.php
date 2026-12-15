<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SaleLine;
use App\Support\Money;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSales;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Settling an unpaid sale-line balance: the amount received now must be
 * above zero and capped at the balance, each settlement is audited with
 * date, amount and user, and a line whose balance reaches zero leaves the
 * unpaid list.
 */
class SaleSettlementTest extends TestCase
{
    use CreatesSales;
    use CreatesUsers;
    use RefreshDatabase;

    public function test_a_part_settlement_reduces_the_balance(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '1500.00']);
        $sale = $this->createSale(['created_by' => $owner->id], [['service' => $service, 'qty' => 2]]);

        $line = SaleLine::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('3000.00', Money::toDecimalString($line->line_total));
        $this->assertSame('0.00', Money::toDecimalString($line->paid_amount));

        $this->actingAs($owner)
            ->post("/sales/{$sale->id}/lines/{$line->id}/pay", ['amount' => '700.00'])
            ->assertRedirect();

        $this->assertSame('700.00', Money::toDecimalString($line->fresh()->paid_amount));
        $this->assertSame('2300.00', bcsub((string) $line->fresh()->line_total, (string) $line->fresh()->paid_amount, 2));

        $audit = AuditLog::query()->where('action', 'SALE_LINE_SETTLEMENT')->firstOrFail();
        $this->assertSame('SaleLine', $audit->entity);
        $this->assertSame($line->id, $audit->entity_id);
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame('700.00', $audit->new_json['settlementAmount']);
        $this->assertSame('700.00', $audit->new_json['paidAmountTotal']);
        $this->assertSame('2300.00', $audit->new_json['balanceAfter']);
    }

    public function test_settling_the_full_balance_marks_the_line_paid_in_full(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '1500.00']);
        $sale = $this->createSale(['created_by' => $owner->id], [['service' => $service, 'qty' => 1]]);
        $line = SaleLine::query()->where('sale_id', $sale->id)->firstOrFail();

        $this->actingAs($owner)
            ->post("/sales/{$sale->id}/lines/{$line->id}/pay", ['amount' => '1500.00'])
            ->assertRedirect();

        $this->assertSame('1500.00', Money::toDecimalString($line->fresh()->paid_amount));
        $this->assertSame('0.00', bcsub((string) $line->fresh()->line_total, (string) $line->fresh()->paid_amount, 2));

        $this->actingAs($owner)->get('/sales/unpaid')
            ->assertOk()
            ->assertDontSee($line->id);
    }

    public function test_a_settlement_must_be_more_than_zero(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '1500.00']);
        $sale = $this->createSale(['created_by' => $owner->id], [['service' => $service, 'qty' => 1]]);
        $line = SaleLine::query()->where('sale_id', $sale->id)->firstOrFail();

        foreach (['0', '0.00', '-100.00'] as $amount) {
            $this->actingAs($owner)
                ->post("/sales/{$sale->id}/lines/{$line->id}/pay", ['amount' => $amount])
                ->assertSessionHasErrors('amount');
        }

        $this->assertSame('0.00', Money::toDecimalString($line->fresh()->paid_amount));
    }

    public function test_a_settlement_cannot_exceed_the_balance(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '1500.00']);
        $sale = $this->createSale(['created_by' => $owner->id], [['service' => $service, 'qty' => 1]]);
        $line = SaleLine::query()->where('sale_id', $sale->id)->firstOrFail();

        $this->actingAs($owner)
            ->post("/sales/{$sale->id}/lines/{$line->id}/pay", ['amount' => '2000.00'])
            ->assertSessionHas('actionError', 'settlementExceedsBalance');

        $this->assertSame('0.00', Money::toDecimalString($line->fresh()->paid_amount));
        $this->assertDatabaseMissing('audit_logs', [
            'entity' => 'SaleLine',
            'entity_id' => $line->id,
            'action' => 'SALE_LINE_SETTLEMENT',
        ]);
    }

    public function test_a_reception_only_settles_lines_on_their_own_sales(): void
    {
        $recA = $this->createUser(['role' => Roles::RECEPTION]);
        $recB = $this->createUser(['role' => Roles::RECEPTION]);
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '1500.00']);

        $saleA = $this->createSale(['created_by' => $recA->id], [['service' => $service, 'qty' => 1]]);
        $lineA = SaleLine::query()->where('sale_id', $saleA->id)->firstOrFail();

        $this->actingAs($recB)
            ->post("/sales/{$saleA->id}/lines/{$lineA->id}/pay", ['amount' => '500.00'])
            ->assertStatus(404);

        $this->assertSame('0.00', Money::toDecimalString($lineA->fresh()->paid_amount));

        // The owner can settle any confirmed sale's lines.
        $this->actingAs($owner)
            ->post("/sales/{$saleA->id}/lines/{$lineA->id}/pay", ['amount' => '500.00'])
            ->assertRedirect();

        $this->assertSame('500.00', Money::toDecimalString($lineA->fresh()->paid_amount));
    }
}
