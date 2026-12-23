<?php

declare(strict_types=1);

namespace App\Support\Inventory;

use App\Models\InventoryBrand;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryType;
use App\Models\Sale;
use App\Support\Audit;
use App\Support\ClinicTime;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * IMS queries: item list, category paths, the editable brand/type lists
 * and the owner analytics aggregation. SQL stays portable (MySQL + SQLite);
 * aggregation runs in PHP over sale-line snapshots.
 */
final class InventoryQueries
{
    /**
     * Flattened category options with their "Glasses › Frame" paths, so new
     * categories (added in the lists screen) appear with no code change.
     *
     * @return list<array{id: string, name: string, path: string, depth: int}>
     */
    public static function categoryOptions(): array
    {
        $rows = InventoryCategory::query()->orderBy('display_order')->orderBy('name')->get();
        $out = [];

        $walk = function (InventoryCategory $category, string $prefix, int $depth) use (&$walk, $rows, &$out): void {
            $path = $prefix === '' ? $category->name : $prefix.' › '.$category->name;
            $out[] = ['id' => $category->id, 'name' => $category->name, 'path' => $path, 'depth' => $depth];

            foreach ($rows->where('parent_id', $category->id) as $child) {
                $walk($child, $path, $depth + 1);
            }
        };

        foreach ($rows->whereNull('parent_id') as $root) {
            $walk($root, '', 0);
        }

        // Orphans (parent since removed) are still selectable on their own.
        $seen = array_column($out, 'id');
        foreach ($rows as $row) {
            if (! in_array($row->id, $seen, true)) {
                $out[] = ['id' => $row->id, 'name' => $row->name, 'path' => $row->name, 'depth' => 0];
            }
        }

        return $out;
    }

    /** @return array<string, string> category id → "Glasses › Frame" path */
    public static function categoryPaths(): array
    {
        $paths = [];
        foreach (self::categoryOptions() as $option) {
            $paths[$option['id']] = $option['path'];
        }

        return $paths;
    }

    /**
     * @param  array{q?: string, categoryId?: string, status?: string}  $filters
     * @return Collection<int, InventoryItem>
     */
    public static function listItems(array $filters): Collection
    {
        $query = InventoryItem::query()->with('category')->orderBy('name');

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $query->where(function (Builder $inner) use ($escaped): void {
                $inner->where('name', 'like', '%'.$escaped.'%')
                    ->orWhere('item_code', 'like', '%'.$escaped.'%')
                    ->orWhere('brand_name', 'like', '%'.$escaped.'%')
                    ->orWhere('type_name', 'like', '%'.$escaped.'%');
            });
        }

        if (! empty($filters['categoryId'])) {
            $query->where('category_id', $filters['categoryId']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], InventoryItem::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }

        return $query->get();
    }

    /** Sellable items for the Sales screen picker (in stock, quantity > 0). */
    public static function listSellableItems(): Collection
    {
        return InventoryItem::query()
            ->sellable()
            ->with('category')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, InventoryBrand> */
    public static function listBrands(): Collection
    {
        return InventoryBrand::query()->orderBy('name')->get();
    }

    /** @return Collection<int, InventoryType> */
    public static function listTypes(): Collection
    {
        return InventoryType::query()->orderBy('name')->get();
    }

    /**
     * Find a brand by (case-insensitive) name, or add it to the editable list.
     * Items store the name as a plain string, so a later rename of the list
     * entry never rewrites existing items.
     *
     * @param  array{id: string, name: string}|null  $actor
     */
    public static function findOrCreateBrand(string $name, ?array $actor = null): InventoryBrand
    {
        $brand = InventoryBrand::query()
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($brand !== null) {
            return $brand;
        }

        $brand = InventoryBrand::create(['name' => $name]);
        Audit::write('InventoryBrand', $brand->id, 'INVENTORY_BRAND_CREATED', null, [
            'name' => $brand->name,
        ], $actor);

        return $brand;
    }

    /**
     * @param  array{id: string, name: string}|null  $actor
     */
    public static function findOrCreateType(string $name, ?array $actor = null): InventoryType
    {
        $type = InventoryType::query()
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($type !== null) {
            return $type;
        }

        $type = InventoryType::create(['name' => $name]);
        Audit::write('InventoryType', $type->id, 'INVENTORY_TYPE_CREATED', null, [
            'name' => $type->name,
        ], $actor);

        return $type;
    }

    /**
     * The default analytics range: this clinic-local month up to today.
     *
     * @return array{from: string, to: string}
     */
    public static function defaultRange(): array
    {
        $tz = Settings::timezone();
        $today = ClinicTime::clinicDateKey(ClinicTime::nowUtc(), $tz);

        return ['from' => substr($today, 0, 8).'01', 'to' => $today];
    }

    /**
     * Resolve the analytics range from raw from/to params: both must be valid
     * date keys, reversed ranges are swapped, anything else falls back to
     * this month.
     *
     * @return array{from: string, to: string}
     */
    public static function resolveRange(?string $from, ?string $to): array
    {
        $re = '/^\d{4}-\d{2}-\d{2}$/';
        $from = is_string($from) && preg_match($re, $from) === 1 ? $from : null;
        $to = is_string($to) && preg_match($re, $to) === 1 ? $to : null;

        if ($from === null || $to === null) {
            return self::defaultRange();
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * IMS analytics for a clinic-local date range: CONFIRMED sales only
     * (voided excluded), grouped by the brand/type snapshots stored on each
     * sale line, most sold first.
     *
     * @return array{byType: list<array{key: string, items: int, total: string}>, byBrand: list<array{key: string, items: int, total: string}>}
     */
    public static function analytics(string $from, string $to): array
    {
        $tz = Settings::timezone();

        $lines = DB::table('sale_lines')
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->leftJoin('inventory_items', 'inventory_items.id', '=', 'sale_lines.inventory_item_id')
            ->whereNotNull('sale_lines.inventory_item_id')
            ->where('sales.status', Sale::STATUS_CONFIRMED)
            ->where('sales.sale_date', '>=', ClinicTime::startOfDay($from, $tz))
            ->where('sales.sale_date', '<', ClinicTime::endOfDay($to, $tz))
            ->select([
                'sale_lines.qty',
                'sale_lines.line_total',
                'sale_lines.inventory_brand_snapshot',
                'sale_lines.inventory_type_snapshot',
                'inventory_items.brand_name',
                'inventory_items.type_name',
            ])
            ->get();

        $byType = [];
        $byBrand = [];

        foreach ($lines as $line) {
            $type = trim((string) ($line->inventory_type_snapshot ?? $line->type_name ?? '')) ?: '—';
            $brand = trim((string) ($line->inventory_brand_snapshot ?? $line->brand_name ?? '')) ?: '—';
            $qty = (int) $line->qty;
            $total = Money::toDecimalString((string) $line->line_total);

            $byType[$type] = [
                'key' => $type,
                'items' => ($byType[$type]['items'] ?? 0) + $qty,
                'total' => bcadd($byType[$type]['total'] ?? '0.00', $total, 2),
            ];
            $byBrand[$brand] = [
                'key' => $brand,
                'items' => ($byBrand[$brand]['items'] ?? 0) + $qty,
                'total' => bcadd($byBrand[$brand]['total'] ?? '0.00', $total, 2),
            ];
        }

        $sort = function (array $rows): array {
            $rows = array_values($rows);
            usort($rows, function (array $a, array $b): int {
                if ($a['items'] !== $b['items']) {
                    return $b['items'] <=> $a['items'];
                }
                $byTotal = bccomp($b['total'], $a['total'], 2);

                return $byTotal !== 0 ? $byTotal : strcmp($a['key'], $b['key']);
            });

            return $rows;
        };

        return ['byType' => $sort($byType), 'byBrand' => $sort($byBrand)];
    }
}
