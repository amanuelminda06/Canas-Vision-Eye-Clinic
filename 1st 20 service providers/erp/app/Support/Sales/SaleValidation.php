<?php

declare(strict_types=1);

namespace App\Support\Sales;

use App\Support\Money;

/**
 * Sale + void-reason validation.
 */
final class SaleValidation
{
    public const MAX_CUSTOM_DESC = 255;

    /**
     * @param  array<string, mixed>  $values
     * @return array{values: array<string, mixed>|null, fields: array<string, string>}
     */
    public static function saleForm(array $values): array
    {
        $fields = [];

        $patientId = self::str($values['patientId'] ?? '');
        if (mb_strlen($patientId) > 64) {
            $fields['patientId'] = 'tooLong';
        }

        $doctorId = self::str($values['doctorId'] ?? '');
        if (mb_strlen($doctorId) > 64) {
            $fields['doctorId'] = 'tooLong';
        }

        $paymentMethod = self::str($values['paymentMethod'] ?? '');
        if (! Constants::isPaymentMethod($paymentMethod)) {
            $fields['paymentMethod'] = 'invalidPaymentMethod';
        }

        $rawLines = is_array($values['lines'] ?? null) ? $values['lines'] : [];
        $lines = [];

        foreach ($rawLines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $isCustom = ! empty($line['isCustom']) || (empty($line['serviceId']) && isset($line['description']));
            $isInventory = ! empty($line['inventoryItemId']);
            $qtyRaw = $line['qty'] ?? null;
            $qtyInt = self::toInt($qtyRaw);

            if ($qtyInt === null) {
                $fields['lines'] = 'invalidQuantity';

                continue;
            }
            if ($qtyInt < 1) {
                $fields['lines'] = 'minQuantity';

                continue;
            }
            if ($qtyInt > Constants::MAX_QTY) {
                $fields['lines'] = 'tooMany';

                continue;
            }

            $notFullyPaid = ! empty($line['notFullyPaid']);
            $paidAmount = null;
            if ($notFullyPaid) {
                $paidRaw = $line['paidAmount'] ?? $line['paid'] ?? null;
                $paidAmount = self::toDecimal($paidRaw);
                if ($paidAmount === null || (float) $paidAmount <= 0) {
                    $fields['lines'] = 'invalidAmount';

                    continue;
                }
                // Will validate paid < lineTotal after computing line total; for now just > 0
            }

            if ($isInventory) {
                $inventoryItemId = self::str($line['inventoryItemId'] ?? '');
                if (mb_strlen($inventoryItemId) < 1 || mb_strlen($inventoryItemId) > 64) {
                    $fields['lines'] = 'required';

                    continue;
                }
                // Optional per-sale price adjustment: validated here, applied
                // only to this sale's line (the IMS price is never changed).
                $unitPrice = null;
                $priceRaw = $line['unitPrice'] ?? null;
                if ($priceRaw !== null && trim(self::str($priceRaw)) !== '') {
                    $priceStr = trim(self::str($priceRaw));
                    if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $priceStr) !== 1 || ! Money::isMoneyInRange($priceStr)) {
                        $fields['lines'] = 'invalidPrice';

                        continue;
                    }
                    $unitPrice = Money::toDecimalString($priceStr);
                }
                $lines[] = [
                    'inventoryItemId' => $inventoryItemId,
                    'qty' => $qtyInt,
                    'unitPrice' => $unitPrice,
                    'notFullyPaid' => $notFullyPaid,
                    'paidAmount' => $notFullyPaid ? $paidAmount : null,
                ];
            } elseif ($isCustom) {
                $desc = trim(self::str($line['description'] ?? ''));
                $priceRaw = $line['unitPrice'] ?? $line['price'] ?? null;
                if ($desc === '' || mb_strlen($desc) > self::MAX_CUSTOM_DESC) {
                    $fields['lines'] = 'required';

                    continue;
                }
                $price = self::toDecimal($priceRaw);
                if ($price === null || (float) $price < 0) {
                    $fields['lines'] = 'invalidPrice';

                    continue;
                }
                $lineTotal = number_format((float) $price * $qtyInt, 2, '.', '');
                if ($notFullyPaid) {
                    if ($paidAmount === null || (float) $paidAmount <= 0 || bccomp($paidAmount, $lineTotal, 2) > 0) {
                        $fields['lines'] = 'invalidAmount';

                        continue;
                    }
                }
                $lines[] = [
                    'isCustom' => true,
                    'description' => $desc,
                    'unitPrice' => $price,
                    'qty' => $qtyInt,
                    'notFullyPaid' => $notFullyPaid,
                    'paidAmount' => $notFullyPaid ? $paidAmount : $lineTotal,
                ];
            } else {
                $serviceId = self::str($line['serviceId'] ?? '');
                $serviceIdOk = mb_strlen($serviceId) >= 1 && mb_strlen($serviceId) <= 64;
                if (! $serviceIdOk) {
                    $fields['lines'] = 'required';

                    continue;
                }
                if ($notFullyPaid) {
                    if ($paidAmount === null || (float) $paidAmount <= 0) {
                        $fields['lines'] = 'invalidAmount';

                        continue;
                    }
                    // will check paidAmount <= lineTotal in Lines after computing
                }
                $lines[] = [
                    'serviceId' => $serviceId,
                    'qty' => $qtyInt,
                    'notFullyPaid' => $notFullyPaid,
                    'paidAmount' => $notFullyPaid ? $paidAmount : null,
                ];
            }
        }

        if (! isset($fields['lines'])) {
            if (count($lines) < 1) {
                $fields['lines'] = 'noLines';
            } elseif (count($lines) > Constants::MAX_SALE_LINES) {
                $fields['lines'] = 'tooManyLines';
            }
        }

        if ($fields !== []) {
            return ['values' => null, 'fields' => $fields];
        }

        return [
            'values' => [
                'patientId' => $patientId,
                'doctorId' => $doctorId,
                'paymentMethod' => $paymentMethod,
                'lines' => $lines,
                'walkIn' => self::str($values['walkIn'] ?? '') === 'true',
            ],
            'fields' => [],
        ];
    }

    public static function voidReason(array $values): array
    {
        $reason = trim(self::str($values['reason'] ?? ''));

        if ($reason === '' || mb_strlen($reason) < 3) {
            return ['value' => null, 'fields' => ['reason' => 'required']];
        }

        if (mb_strlen($reason) > Constants::MAX_REASON) {
            return ['value' => null, 'fields' => ['reason' => 'tooLong']];
        }

        return ['value' => $reason, 'fields' => []];
    }

    public static function parseLines(mixed $raw): array
    {
        if (! is_string($raw)) {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }
        // Must be a list (indexed array)
        if (array_values($decoded) !== $decoded && $decoded !== []) {
            // Check if associative
            if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
                return [];
            }
        }

        return $decoded;
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? $value : (string) $value;
    }

    private static function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }
        if (! is_string($value) || preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        return (int) $value;
    }

    private static function toDecimal(mixed $value): ?string
    {
        if (is_int($value)) {
            return number_format($value, 2, '.', '');
        }
        if (is_float($value)) {
            return number_format($value, 2, '.', '');
        }
        if (is_string($value) && is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return null;
    }
}
