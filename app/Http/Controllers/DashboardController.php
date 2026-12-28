<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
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
        [$startDate, $endDate] = $this->period($request);

        return Inertia::render('dashboard', [
            ...$this->report($startDate, $endDate),
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    public function exportExcel(Request $request)
    {
        [$startDate, $endDate] = $this->period($request);

        return Excel::download(new DashboardExport($this->report($startDate, $endDate)), 'reporte-dashboard-'.$startDate.'-'.$endDate.'.xlsx');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function period(Request $request): array
    {
        return [
            $request->get('start_date', Carbon::now()->startOfMonth()->format('Y-m-d')),
            $request->get('end_date', Carbon::now()->endOfMonth()->format('Y-m-d')),
        ];
    }

    /**
     * Totals, rankings and daily series of the period; the screen and the Excel export share them.
     *
     * @return array<string, mixed>
     */
    private function report(string $startDate, string $endDate): array
    {
        $totalSales = Sale::notCancelled()->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate)->sum('total');
        $newCustomers = Customer::whereDate('created_at', '>=', $startDate)->whereDate('created_at', '<=', $endDate)->count();

        $unpaidSales = Sale::whereDate('date', '>=', $startDate)
            ->whereDate('date', '<=', $endDate)
            ->whereIn('payment_status', PaymentStatus::owingCases())
            ->with('payments')
            ->get();

        $unpaidBalance = $unpaidSales->sum(fn ($s) => $s->total - $s->payments->sum('amount'));

        $topProducts = DB::table('sale_products')
            ->join('products', 'sale_products.product_id', '=', 'products.id')
            ->join('sales', 'sale_products.sale_id', '=', 'sales.id')
            ->where('sales.payment_status', '!=', PaymentStatus::Cancelled->value)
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

        return [
            'totalSales' => $totalSales,
            'newCustomers' => $newCustomers,
            'monthSales' => $totalSales,
            'unpaidBalance' => $unpaidBalance,
            'topProducts' => $topProducts,
            'dailySales' => $dailySales,
            'salesBySeller' => $salesBySeller,
        ];
    }
}
