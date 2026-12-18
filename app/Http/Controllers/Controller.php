<?php

namespace App\Http\Controllers;

use App\Models\Sale;

abstract class Controller
{
    /** Un vendedor no opera ventas que no son suyas, ni sus pagos y entregas. */
    protected function ensureSaleVisible(?Sale $sale): void
    {
        $user = auth()->user();

        abort_unless($sale ? $sale->isVisibleTo($user) : ! $user->isVendedor(), 403, 'Solo podés operar tus ventas, de tu punto de venta.');
    }
}
