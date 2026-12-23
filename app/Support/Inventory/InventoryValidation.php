<?php

declare(strict_types=1);

namespace App\Support\Inventory;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Support\Money;

/**
 * IMS item form validation. Error values are `validation.*` i18n keys,
 * matching the service/sale forms.
 */
final class InventoryValidation
{
    public const MAX_NAME = 120;

    public const MAX_CODE = 64;

    public const MAX_BRAND_TYPE = 120;

    public const MAX_REASON = 300;

    /**
     * @param  array<string, mixed>  $values
     * @param  string|null  $ignoreItemId  item being edited (its own code is allowed)
     * @return array{values: array<string, mixed>|null, fields: array<string, string>}
     */
    public static function itemForm(array $values, ?string $ignoreItemId = null): array
    {
        $fields = [];

        $categoryId = trim(self::str($values['categoryId'] ?? ''));
        if ($categoryId === '') {
            $fields['categoryId'] = 'required';
        } elseif (mb_strlen($categoryId) > 64 || InventoryCategory::query()->whereKey($categoryId)->doesntExist()) {
            $fields['categoryId'] = 'invalidCategory';
        }

        $name = trim(self::str($values['name'] ?? ''));
        if ($name === '') {
            $fields['name'] = 'required';
        } elseif (mb_strlen($name) > self::MAX_NAME) {
            $fields['name'] = 'tooLong';
        }

        $itemCode = trim(self::str($values['itemCode'] ?? ''));
        if ($itemCode === '') {
            $fields['itemCode'] = 'required';
        } elseif (mb_strlen($itemCode) > self::MAX_CODE) {
            $fields['itemCode'] = 'tooLong';
        } else {
            $taken = InventoryItem::query()
                ->where('item_code', $itemCode)
                ->when($ignoreItemId !== null, fn ($q) => $q->whereKeyNot($ignoreItemId))
                ->exists();
            if ($taken) {
                $fields['itemCode'] = 'itemCodeTaken';
            }
        }

        $brandName = trim(self::str($values['brandName'] ?? ''));
        if ($brandName === '') {
            $fields['brandName'] = 'required';
        } elseif (mb_strlen($brandName) > self::MAX_BRAND_TYPE) {
            $fields['brandName'] = 'tooLong';
        }

        $typeName = trim(self::str($values['typeName'] ?? ''));
        if ($typeName === '') {
            $fields['typeName'] = 'required';
        } elseif (mb_strlen($typeName) > self::MAX_BRAND_TYPE) {
            $fields['typeName'] = 'tooLong';
        }

        $priceRaw = trim(self::str($values['price'] ?? ''));
        $price = null;
        if ($priceRaw === '') {
            $fields['price'] = 'required';
        } elseif (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $priceRaw) !== 1 || ! Money::isMoneyInRange($priceRaw)) {
            $fields['price'] = 'invalidPrice';
        } else {
            $price = Money::toDecimalString($priceRaw);
        }

        $quantityRaw = trim(self::str($values['quantity'] ?? ''));
        $quantity = null;
        if ($quantityRaw === '') {
            $fields['quantity'] = 'required';
        } elseif (preg_match('/^\d+$/', $quantityRaw) !== 1 || (int) $quantityRaw > 999999) {
            $fields['quantity'] = 'invalidQuantity';
        } else {
            $quantity = (int) $quantityRaw;
        }

        if ($fields !== []) {
            return ['values' => null, 'fields' => $fields];
        }

        return [
            'values' => [
                'categoryId' => $categoryId,
                'name' => $name,
                'itemCode' => $itemCode,
                'brandName' => $brandName,
                'typeName' => $typeName,
                'price' => $price,
                'quantity' => $quantity,
            ],
            'fields' => [],
        ];
    }

    /**
     * Damage / expiry / back-to-stock form: status plus a reason, which is
     * required (3..300 chars) unless the item is returning to stock.
     *
     * @param  array<string, mixed>  $values
     * @return array{values: array{status: string, reason: ?string}|null, fields: array<string, string>}
     */
    public static function statusForm(array $values): array
    {
        $status = trim(self::str($values['status'] ?? ''));
        if (! in_array($status, InventoryItem::STATUSES, true)) {
            return ['values' => null, 'fields' => ['status' => 'invalidStatus']];
        }

        $reason = trim(self::str($values['reason'] ?? ''));
        if ($status === InventoryItem::STATUS_IN_STOCK) {
            return ['values' => ['status' => $status, 'reason' => null], 'fields' => []];
        }

        if (mb_strlen($reason) < 3) {
            return ['values' => null, 'fields' => ['reason' => 'required']];
        }
        if (mb_strlen($reason) > self::MAX_REASON) {
            return ['values' => null, 'fields' => ['reason' => 'tooLong']];
        }

        return ['values' => ['status' => $status, 'reason' => $reason], 'fields' => []];
    }

    /**
     * A single brand/type/category name (owner list management).
     *
     * @param  array<string, mixed>  $values
     * @return array{value: ?string, fields: array<string, string>}
     */
    public static function listName(array $values, string $key = 'name'): array
    {
        $name = trim(self::str($values[$key] ?? ''));
        if ($name === '') {
            return ['value' => null, 'fields' => [$key => 'required']];
        }
        if (mb_strlen($name) > self::MAX_BRAND_TYPE) {
            return ['value' => null, 'fields' => [$key => 'tooLong']];
        }

        return ['value' => $name, 'fields' => []];
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? $value : (string) $value;
    }
}
