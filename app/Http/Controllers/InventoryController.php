<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\InventoryBrand;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryType;
use App\Support\Audit;
use App\Support\ClinicTime;
use App\Support\Inventory\InventoryQueries;
use App\Support\Inventory\InventoryValidation;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inventory Management System (IMS): a section of its own, separate from
 * Sales. OWNER + RECEPTION register/edit items and record damage/expiry;
 * the brand/type/category lists are OWNER-only (routes/web.php).
 *
 * Every write is audited (INVENTORY_*). Items are never hard-deleted.
 * Brand/type are stored on the item as plain strings: picking from the
 * editable list or typing a new value both end up as the item's string,
 * and renaming a list entry never rewrites existing items.
 */
class InventoryController extends Controller
{
    /** GET /inventory — item list + filters. */
    public function index(Request $request): Response
    {
        $filters = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'categoryId' => mb_substr((string) $request->query('categoryId', ''), 0, 64),
            'status' => (string) $request->query('status', ''),
        ];
        if (! in_array($filters['status'], InventoryItem::STATUSES, true)) {
            $filters['status'] = '';
        }

        return response()->view('inventory.index', [
            'rows' => InventoryQueries::listItems($filters),
            'filters' => $filters,
            'categories' => InventoryQueries::categoryOptions(),
            'categoryPaths' => InventoryQueries::categoryPaths(),
            'isOwner' => $request->user()->role === 'OWNER',
        ]);
    }

    /** GET /inventory/new — register-item form. */
    public function create(): Response
    {
        return response()->view('inventory.form', $this->formData('create', null, route('inventory.store')));
    }

    /** POST /inventory — register an item. */
    public function store(Request $request): RedirectResponse
    {
        $validated = InventoryValidation::itemForm($request->all());

        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];
        $actor = $this->actor($request);

        InventoryQueries::findOrCreateBrand($values['brandName'], $actor);
        InventoryQueries::findOrCreateType($values['typeName'], $actor);

        $item = InventoryItem::create([
            'category_id' => $values['categoryId'],
            'name' => $values['name'],
            'item_code' => $values['itemCode'],
            'brand_name' => $values['brandName'],
            'type_name' => $values['typeName'],
            'price' => $values['price'],
            'quantity' => $values['quantity'],
            'status' => InventoryItem::STATUS_IN_STOCK,
            'created_by' => $actor['id'],
        ]);

        Audit::write('InventoryItem', $item->id, 'INVENTORY_ITEM_CREATED', null, [
            'categoryId' => $item->category_id,
            'name' => $item->name,
            'itemCode' => $item->item_code,
            'brandName' => $item->brand_name,
            'typeName' => $item->type_name,
            'price' => Money::toDecimalString($item->price),
            'quantity' => (int) $item->quantity,
            'status' => $item->status,
        ], $actor);

        return redirect('/inventory');
    }

    /** GET /inventory/{id}/edit — edit form + status (damage/expiry) form. */
    public function edit(string $id): Response
    {
        $item = InventoryItem::find($id);
        if ($item === null) {
            abort(404);
        }

        return response()->view('inventory.form', $this->formData('edit', $item, route('inventory.update', $item->id)));
    }

    /** POST /inventory/{id} — update details, price and quantity. */
    public function update(Request $request, string $id): RedirectResponse
    {
        $item = InventoryItem::find($id);
        if ($item === null) {
            abort(404);
        }

        $validated = InventoryValidation::itemForm($request->all(), $item->id);

        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];
        $actor = $this->actor($request);

        $before = [
            'categoryId' => $item->category_id,
            'name' => $item->name,
            'itemCode' => $item->item_code,
            'brandName' => $item->brand_name,
            'typeName' => $item->type_name,
            'price' => Money::toDecimalString($item->price),
            'quantity' => (int) $item->quantity,
        ];

        InventoryQueries::findOrCreateBrand($values['brandName'], $actor);
        InventoryQueries::findOrCreateType($values['typeName'], $actor);

        $item->fill([
            'category_id' => $values['categoryId'],
            'name' => $values['name'],
            'item_code' => $values['itemCode'],
            'brand_name' => $values['brandName'],
            'type_name' => $values['typeName'],
            'price' => $values['price'],
            'quantity' => $values['quantity'],
        ])->save();

        $after = [
            'categoryId' => $item->category_id,
            'name' => $item->name,
            'itemCode' => $item->item_code,
            'brandName' => $item->brand_name,
            'typeName' => $item->type_name,
            'price' => Money::toDecimalString($item->price),
            'quantity' => (int) $item->quantity,
        ];

        $diff = Audit::diffObjects($before, $after);
        if (Audit::hasChanges($diff)) {
            Audit::write('InventoryItem', $id, 'INVENTORY_ITEM_UPDATED', $before, $after, $actor);
        }

        return redirect('/inventory');
    }

    /** POST /inventory/{id}/status — record damage/expiry (reason required) or return to stock. */
    public function setStatus(Request $request, string $id): RedirectResponse
    {
        $item = InventoryItem::find($id);
        if ($item === null) {
            abort(404);
        }

        $validated = InventoryValidation::statusForm($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $values = $validated['values'];

        if ($item->status === $values['status'] && ($item->status_reason ?? null) === $values['reason']) {
            return back();
        }

        $before = ['status' => $item->status, 'statusReason' => $item->status_reason];
        $item->forceFill([
            'status' => $values['status'],
            'status_reason' => $values['reason'],
            'status_changed_at' => ClinicTime::nowUtc(),
        ])->save();

        Audit::write('InventoryItem', $id, 'INVENTORY_STATUS_CHANGED', $before, [
            'status' => $item->status,
            'statusReason' => $item->status_reason,
        ], $this->actor($request));

        return back();
    }

    /** GET /inventory/lists — OWNER-only brand/type/category list management. */
    public function lists(): Response
    {
        return response()->view('inventory.lists', [
            'brands' => InventoryQueries::listBrands(),
            'types' => InventoryQueries::listTypes(),
            'categories' => InventoryQueries::categoryOptions(),
        ]);
    }

    /** POST /inventory/lists/brands — OWNER adds a brand to the list. */
    public function storeBrand(Request $request): RedirectResponse
    {
        $validated = InventoryValidation::listName($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $name = $validated['value'];
        $exists = InventoryBrand::query()->whereRaw('LOWER(name) = LOWER(?)', [$name])->exists();
        if ($exists) {
            return back()->withErrors(['name' => 'itemCodeTaken'])->withInput();
        }

        $brand = InventoryBrand::create(['name' => $name]);
        Audit::write('InventoryBrand', $brand->id, 'INVENTORY_BRAND_CREATED', null, ['name' => $brand->name], $this->actor($request));

        return back();
    }

    /** POST /inventory/lists/brands/{id} — OWNER renames a brand (items keep their value). */
    public function renameBrand(Request $request, string $id): RedirectResponse
    {
        $brand = InventoryBrand::find($id);
        if ($brand === null) {
            abort(404);
        }

        $validated = InventoryValidation::listName($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        if ($brand->name === $validated['value']) {
            return back();
        }

        $taken = InventoryBrand::query()
            ->whereKeyNot($brand->id)
            ->whereRaw('LOWER(name) = LOWER(?)', [$validated['value']])
            ->exists();
        if ($taken) {
            return back()->withErrors(['name' => 'itemCodeTaken'])->withInput();
        }

        $old = $brand->name;
        $brand->forceFill(['name' => $validated['value']])->save();

        Audit::write('InventoryBrand', $id, 'INVENTORY_BRAND_RENAMED', ['name' => $old], ['name' => $brand->name], $this->actor($request));

        return back();
    }

    /** POST /inventory/lists/types — OWNER adds a type to the list. */
    public function storeType(Request $request): RedirectResponse
    {
        $validated = InventoryValidation::listName($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $name = $validated['value'];
        $exists = InventoryType::query()->whereRaw('LOWER(name) = LOWER(?)', [$name])->exists();
        if ($exists) {
            return back()->withErrors(['name' => 'itemCodeTaken'])->withInput();
        }

        $type = InventoryType::create(['name' => $name]);
        Audit::write('InventoryType', $type->id, 'INVENTORY_TYPE_CREATED', null, ['name' => $type->name], $this->actor($request));

        return back();
    }

    /** POST /inventory/lists/types/{id} — OWNER renames a type (items keep their value). */
    public function renameType(Request $request, string $id): RedirectResponse
    {
        $type = InventoryType::find($id);
        if ($type === null) {
            abort(404);
        }

        $validated = InventoryValidation::listName($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        if ($type->name === $validated['value']) {
            return back();
        }

        $taken = InventoryType::query()
            ->whereKeyNot($type->id)
            ->whereRaw('LOWER(name) = LOWER(?)', [$validated['value']])
            ->exists();
        if ($taken) {
            return back()->withErrors(['name' => 'itemCodeTaken'])->withInput();
        }

        $old = $type->name;
        $type->forceFill(['name' => $validated['value']])->save();

        Audit::write('InventoryType', $id, 'INVENTORY_TYPE_RENAMED', ['name' => $old], ['name' => $type->name], $this->actor($request));

        return back();
    }

    /** POST /inventory/lists/categories — OWNER adds a category (optionally under a parent). */
    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = InventoryValidation::listName($request->all());
        if ($validated['fields'] !== []) {
            return back()->withErrors($validated['fields'])->withInput();
        }

        $parentId = trim((string) $request->input('parentId', ''));
        if ($parentId !== '' && InventoryCategory::query()->whereKey($parentId)->doesntExist()) {
            return back()->withErrors(['parentId' => 'invalidCategory'])->withInput();
        }

        $category = DB::transaction(function () use ($validated, $parentId): InventoryCategory {
            $order = (int) InventoryCategory::query()->max('display_order');

            return InventoryCategory::create([
                'name' => $validated['value'],
                'parent_id' => $parentId === '' ? null : $parentId,
                'display_order' => $order + 1,
            ]);
        });

        Audit::write('InventoryCategory', $category->id, 'INVENTORY_CATEGORY_CREATED', null, [
            'name' => $category->name,
            'parentId' => $category->parent_id,
        ], $this->actor($request));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(string $mode, ?InventoryItem $item, string $action): array
    {
        return [
            'mode' => $mode,
            'item' => $item,
            'action' => $action,
            'categories' => InventoryQueries::categoryOptions(),
            'brands' => InventoryQueries::listBrands(),
            'types' => InventoryQueries::listTypes(),
        ];
    }

    /**
     * @return array{id: string, name: string}
     */
    private function actor(Request $request): array
    {
        $user = $request->user();

        return ['id' => $user->id, 'name' => $user->name];
    }
}
