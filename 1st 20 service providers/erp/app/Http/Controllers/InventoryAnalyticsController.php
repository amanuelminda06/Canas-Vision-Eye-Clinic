<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Inventory\InventoryQueries;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * IMS analytics (OWNER only, route-gated): confirmed IMS sales by type and
 * by brand over a clinic-local date range (default: this month).
 */
class InventoryAnalyticsController extends Controller
{
    /** GET /inventory/analytics — sales by type and by brand, most sold first. */
    public function index(Request $request): Response
    {
        $range = InventoryQueries::resolveRange(
            $request->query('from') !== null ? (string) $request->query('from') : null,
            $request->query('to') !== null ? (string) $request->query('to') : null,
        );

        $analytics = InventoryQueries::analytics($range['from'], $range['to']);

        return response()->view('inventory.analytics', [
            'from' => $range['from'],
            'to' => $range['to'],
            'byType' => $analytics['byType'],
            'byBrand' => $analytics['byBrand'],
        ]);
    }
}
