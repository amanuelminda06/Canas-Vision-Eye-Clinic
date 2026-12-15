<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\Sale;
use App\Support\Audit;
use App\Support\ClinicTime;
use App\Support\Sales\SaleQueries;
use App\Support\Sales\SaleValidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Void flow, ported from the void actions in src/modules/sales/actions.ts.
 *
 * Rules preserved:
 * - Only CONFIRMED sales can be voided (`notConfirmed` otherwise).
 * - A direct void is OWNER-only; a request can come from OWNER or RECEPTION.
 * - At most one pending request (`alreadyRequested`); approve/reject need one
 *   (`noRequest`).
 * - Approve reuses the requester's reason and sets `voidedBy` to the approver.
 * - Reject clears the request fields and stores the reject text only in the
 *   audit.
 */
class SaleVoidController extends Controller
{
    /** GET /sales/voids — the OWNER void inbox. */
    public function index(): Response
    {
        return response()->view('sales.voids', [
            'rows' => SaleQueries::listVoidRequests(),
        ]);
    }

    /** POST /sales/{id}/void-request — RECEPTION (or OWNER) asks to void. */
    public function request(Request $request, string $id): RedirectResponse
    {
        $sale = Sale::find($id);

        if ($sale === null) {
            abort(404);
        }

        $validated = SaleValidation::voidReason($request->all());
        if ($validated['fields'] !== []) {
            return $this->backToSale($id)->withErrors($validated['fields']);
        }

        if ($sale->status !== Sale::STATUS_CONFIRMED) {
            return $this->backToSale($id)->with('actionError', 'notConfirmed');
        }

        if ($sale->void_requested_by !== null) {
            return $this->backToSale($id)->with('actionError', 'alreadyRequested');
        }

        $actor = $request->user();
        $sale->forceFill([
            'void_requested_by' => $actor->id,
            'void_request_reason' => $validated['value'],
        ])->save();

        Audit::write('Sale', $id, 'SALE_VOID_REQUESTED', null, [
            'voidRequestedBy' => $actor->id,
            'voidRequestReason' => $validated['value'],
        ], ['id' => $actor->id, 'name' => $actor->name]);

        return $this->backToSale($id);
    }

    /** POST /sales/{id}/void — OWNER voids a confirmed sale directly. */
    public function void(Request $request, string $id): RedirectResponse
    {
        $sale = Sale::find($id);

        if ($sale === null) {
            abort(404);
        }

        $validated = SaleValidation::voidReason($request->all());
        if ($validated['fields'] !== []) {
            return $this->backToSale($id)->withErrors($validated['fields']);
        }

        if ($sale->status !== Sale::STATUS_CONFIRMED) {
            return $this->backToSale($id)->with('actionError', 'notConfirmed');
        }

        $actor = $request->user();
        $sale->load('lines');
        $stockChanges = [];
        DB::transaction(function () use ($sale, $actor, $validated, &$stockChanges): void {
            $sale->forceFill([
                'status' => Sale::STATUS_VOIDED,
                'voided_by' => $actor->id,
                'void_reason' => $validated['value'],
                'voided_at' => ClinicTime::nowUtc(),
            ])->save();
            $this->restoreInventoryStock($sale, $stockChanges);
        });
        $this->auditStockRestored($stockChanges, $sale, $actor);

        Audit::write('Sale', $id, 'SALE_VOIDED',
            ['status' => 'CONFIRMED'],
            ['status' => 'VOIDED', 'voidedBy' => $actor->id, 'voidReason' => $validated['value']],
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return redirect('/sales');
    }

    /** POST /sales/{id}/void-approve — OWNER approves (requester's reason). */
    public function approve(Request $request, string $id): RedirectResponse
    {
        $sale = Sale::find($id);

        if ($sale === null) {
            abort(404);
        }

        if ($sale->status !== Sale::STATUS_CONFIRMED) {
            return $this->backToSale($id)->with('actionError', 'notConfirmed');
        }

        if ($sale->void_requested_by === null) {
            return $this->backToSale($id)->with('actionError', 'noRequest');
        }

        $actor = $request->user();
        $requester = $sale->void_requested_by;
        $reason = $sale->void_request_reason;

        $sale->load('lines');
        $stockChanges = [];
        DB::transaction(function () use ($sale, $actor, $reason, &$stockChanges): void {
            $sale->forceFill([
                'status' => Sale::STATUS_VOIDED,
                'voided_by' => $actor->id,
                'void_reason' => $reason,
                'voided_at' => ClinicTime::nowUtc(),
            ])->save();
            $this->restoreInventoryStock($sale, $stockChanges);
        });
        $this->auditStockRestored($stockChanges, $sale, $actor);

        Audit::write('Sale', $id, 'SALE_VOID_APPROVED',
            ['status' => 'CONFIRMED', 'voidRequestedBy' => $requester],
            ['status' => 'VOIDED', 'voidedBy' => $actor->id, 'voidReason' => $reason],
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return redirect('/sales/voids');
    }

    /** POST /sales/{id}/void-reject — OWNER rejects; sale stays confirmed. */
    public function reject(Request $request, string $id): RedirectResponse
    {
        $sale = Sale::find($id);

        if ($sale === null) {
            abort(404);
        }

        $validated = SaleValidation::voidReason($request->all());
        if ($validated['fields'] !== []) {
            return $this->backToSale($id)->withErrors($validated['fields']);
        }

        if ($sale->status !== Sale::STATUS_CONFIRMED) {
            return $this->backToSale($id)->with('actionError', 'notConfirmed');
        }

        if ($sale->void_requested_by === null) {
            return $this->backToSale($id)->with('actionError', 'noRequest');
        }

        $requester = $sale->void_requested_by;
        $requestReason = $sale->void_request_reason;

        $sale->forceFill([
            'void_requested_by' => null,
            'void_request_reason' => null,
        ])->save();

        $actor = $request->user();
        Audit::write('Sale', $id, 'SALE_VOID_REQUEST_REJECTED',
            ['voidRequestedBy' => $requester, 'voidRequestReason' => $requestReason],
            ['rejectReason' => $validated['value']],
            ['id' => $actor->id, 'name' => $actor->name],
        );

        return $this->backToSale($id);
    }

    private function backToSale(string $id): RedirectResponse
    {
        return redirect("/sales/{$id}");
    }

    /**
     * Give sold IMS quantities back to stock when a sale is voided. Must run
     * inside the void transaction; the item's status is left untouched.
     *
     * @param  list<array{itemId: string, before: int, after: int, qty: int}>  $changes
     */
    private function restoreInventoryStock(Sale $sale, array &$changes): void
    {
        foreach ($sale->lines as $line) {
            if (empty($line->inventory_item_id)) {
                continue;
            }
            $item = InventoryItem::query()->whereKey($line->inventory_item_id)->lockForUpdate()->first();
            if ($item === null) {
                continue;
            }
            $before = (int) $item->quantity;
            $after = $before + (int) $line->qty;
            $item->forceFill(['quantity' => $after])->save();
            $changes[] = ['itemId' => $item->id, 'before' => $before, 'after' => $after, 'qty' => (int) $line->qty];
        }
    }

    /**
     * @param  list<array{itemId: string, before: int, after: int, qty: int}>  $changes
     */
    private function auditStockRestored(array $changes, Sale $sale, object $actor): void
    {
        foreach ($changes as $change) {
            Audit::write('InventoryItem', $change['itemId'], 'INVENTORY_STOCK_RESTORED',
                ['quantity' => $change['before']],
                ['quantity' => $change['after'], 'qtyRestored' => $change['qty'], 'saleId' => $sale->id],
                ['id' => $actor->id, 'name' => $actor->name]);
        }
    }
}
