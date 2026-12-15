<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PurchaseHistoryController extends Controller
{
    public function index(Request $request): Response
    {
        try {
            $orders = $request->user()->orders()
                ->with(['latestPayment', 'reconciliationPayment'])
                ->latest()->orderByDesc('id')
                ->simplePaginate(15);
        } catch (QueryException $exception) {
            report($exception);
            $orders = null;
        }

        return response()->view('purchase-history', ['orders' => $orders], $orders === null ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
