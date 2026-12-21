<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserPurchaseController extends Controller
{
    public function index(Request $request): Response
    {
        $customer = $request->user()->customer;

        $sales = $customer
            ? Sale::where('customer_id', $customer->id)
                ->with(['products', 'payments'])
                ->latest()
                ->get()
            : collect();

        return Inertia::render('user/purchases', [
            'sales' => $sales,
        ]);
    }
}
