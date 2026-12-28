<?php

namespace App\Http\Controllers;

use App\Exports\DashboardExport;
use App\Models\Customer;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth()->format('Y-m-d'));

        $totalSales = Sale::notCancelled()->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate)->sum('total');
        $newCustomers = Customer::whereDate('created_at', '>=', $startDate)->whereDate('created_at', '<=', $endDate)->count();
        $monthSales = $totalSales;

        $unpaidSales = Sale::whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->whereIn('payment_status', \App\Enums\PaymentStatus::owingCases())
            ->with('payments')
            ->get();

        $unpaidBalance = $unpaidSales->sum(fn ($s) => $s->total - $s->payments->sum('amount'));

        $topProducts = DB::table('sale_products')
            ->join('products', 'sale_products.product_id', '=', 'products.id')
            ->join('sales', 'sale_products.sale_id', '=', 'sales.id')
            ->where('sales.payment_status', '!=', \App\Enums\PaymentStatus::Cancelled->value)
            ->whereDate('sales.date', '>=', $startDate)
            ->whereDate('sales.date', '<=', $endDate)
            ->select('products.name', DB::raw('SUM(sale_products.quantity) as total_sold'))
            ->groupBy('products.id', 'products.name')
            ->orderBy('total_sold', 'desc')
            ->limit(5)
            ->get();

        $dailySales = Sale::notCancelled()->whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->select(DB::raw('DATE(date) as sale_day'), DB::raw('SUM(total) as day_total'))
            ->groupBy('sale_day')
            ->orderBy('sale_day')
            ->get();

        $salesBySeller = Sale::notCancelled()->join('users', 'sales.user_id', '=', 'users.id')
            ->whereDate('sales.date', '>=', $startDate)
            ->whereDate('sales.date', '<=', $endDate)
            ->select('users.name', DB::raw('COUNT(*) as sales_count'), DB::raw('SUM(sales.total) as total_amount'))
            ->groupBy('users.id', 'users.name')
            ->orderBy('total_amount', 'desc')
            ->get();

        return Inertia::render('dashboard', [
            'totalSales' => $totalSales,
            'newCustomers' => $newCustomers,
            'monthSales' => $monthSales,
            'unpaidBalance' => $unpaidBalance,
            'topProducts' => $topProducts,
            'dailySales' => $dailySales,
            'salesBySeller' => $salesBySeller,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function exportExcel(Request $request)
    {
        $startDate = $request->get('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', Carbon::now()->endOfMonth()->format('Y-m-d'));

        $totalSales = Sale::notCancelled()->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate)->sum('total');
        $newCustomers = Customer::whereDate('created_at', '>=', $startDate)->whereDate('created_at', '<=', $endDate)->count();

        $unpaidSales = Sale::whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->whereIn('payment_status', \App\Enums\PaymentStatus::owingCases())
            ->with('payments')
            ->get();

        $unpaidBalance = $unpaidSales->sum(fn ($s) => $s->total - $s->payments->sum('amount'));

        $topProducts = DB::table('sale_products')
            ->join('products', 'sale_products.product_id', '=', 'products.id')
            ->join('sales', 'sale_products.sale_id', '=', 'sales.id')
            ->where('sales.payment_status', '!=', \App\Enums\PaymentStatus::Cancelled->value)
            ->whereDate('sales.date', '>=', $startDate)
            ->whereDate('sales.date', '<=', $endDate)
            ->select('products.name', DB::raw('SUM(sale_products.quantity) as total_sold'))
            ->groupBy('products.id', 'products.name')
            ->orderBy('total_sold', 'desc')
            ->limit(5)
            ->get();

        $dailySales = Sale::notCancelled()->whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->select(DB::raw('DATE(date) as sale_day'), DB::raw('SUM(total) as day_total'))
            ->groupBy('sale_day')
            ->orderBy('sale_day')
            ->get();

        $salesBySeller = Sale::notCancelled()->join('users', 'sales.user_id', '=', 'users.id')
            ->whereDate('sales.date', '>=', $startDate)
            ->whereDate('sales.date', '<=', $endDate)
            ->select('users.name', DB::raw('COUNT(*) as sales_count'), DB::raw('SUM(sales.total) as total_amount'))
            ->groupBy('users.id', 'users.name')
            ->orderBy('total_amount', 'desc')
            ->get();

        $data = compact('totalSales', 'newCustomers', 'unpaidBalance', 'topProducts', 'dailySales', 'salesBySeller');
        $data['monthSales'] = $totalSales;

        return Excel::download(new DashboardExport($data), 'reporte-dashboard-'.$startDate.'-'.$endDate.'.xlsx');
    }
}
