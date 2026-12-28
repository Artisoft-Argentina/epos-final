<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Customer;
use App\Models\State;
use App\Models\User;
use App\Services\AfipService;
use App\Services\CustomerLinkService;
use App\Services\CustomerMergeService;
use App\Traits\HasToastNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use InvalidArgumentException;

class CustomerController extends Controller
{
    use HasToastNotifications;

    public function index(Request $request)
    {
        $query = Customer::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('business_name', 'ILIKE', "%{$search}%")
                    ->orWhere('fantasy_name', 'ILIKE', "%{$search}%")
                    ->orWhere('tax_id', 'ILIKE', "%{$search}%")
                    ->orWhere('dni', 'ILIKE', "%{$search}%")
                    ->orWhere('email', 'ILIKE', "%{$search}%")
                    ->orWhere('phone', 'ILIKE', "%{$search}%");
            });
        }

        if ($request->filled('active')) {
            $query->where('active', $request->boolean('active'));
        }

        if ($request->filled('tax_status')) {
            $query->where('tax_status', $request->tax_status);
        }

        return Inertia::render('Customers/Index', [
            'customers' => $query->orderBy('business_name')->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'active', 'tax_status']),
            'kpis' => [
                'total' => Customer::count(),
                'active' => Customer::where('active', true)->count(),
                'new_month' => Customer::whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Customers/Create', [
            'states' => State::orderBy('name')->get(),
            'cities' => City::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($request->validate($this->rules($request), $this->messages()));
        app(CustomerLinkService::class)->linkVerifiedUserTo($customer);

        return redirect()->route('customers.index')
            ->with('success', 'Cliente creado correctamente.');
    }

    public function edit(Customer $customer)
    {
        return Inertia::render('Customers/Edit', [
            'customer' => $customer,
            'states' => State::orderBy('name')->get(),
            'cities' => City::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($request->validate($this->rules($request, $customer), $this->messages()));
        app(CustomerLinkService::class)->linkVerifiedUserTo($customer);

        return redirect()->route('customers.index')
            ->with('success', 'Cliente actualizado correctamente.');
    }

    public function toggleActive(Customer $customer)
    {
        $customer->update(['active' => ! $customer->active]);

        return back()->with('success', $customer->active ? 'Cliente activado.' : 'Cliente desactivado.');
    }

    public function show(Customer $customer)
    {
        [$sales, $summary] = $this->accountStatement($customer);
        $visibleSales = $customer->sales()->visibleTo(auth()->user())->pluck('id')->flip();

        return Inertia::render('Customers/Show', [
            'customer' => $customer->load(['city', 'state']),
            'linked_user' => $customer->user?->only(['id', 'name', 'email']),
            'movements' => $this->accountMovements($sales)
                ->map(fn (array $movement) => [...$movement, 'can_open' => $visibleSales->has($movement['sale_id'])]),
            'summary' => $summary,
        ]);
    }

    public function linkUser(Request $request, Customer $customer, CustomerLinkService $links)
    {
        $data = $request->validate(['email' => 'required|email|exists:users,email'], [
            'email.exists' => 'No hay un usuario con ese email.',
        ]);

        try {
            $links->link($customer, User::query()->where('email', $data['email'])->firstOrFail());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cliente vinculado al usuario.');
    }

    /**
     * Usuarios de la tienda sin cliente cuyo nombre o email contienen el texto buscado.
     */
    public function searchUsers(Request $request): JsonResponse
    {
        $term = mb_strtolower(trim((string) $request->query('q')));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return response()->json(
            User::query()->role('cliente')->whereDoesntHave('customer')
                ->where(fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]))
                ->orderBy('name')->limit(8)->get(['id', 'name', 'email'])
                ->map(fn (User $user) => $user->only(['id', 'name', 'email']))
                ->values()
        );
    }

    /**
     * Clientes cuyo nombre, documento o email contienen el texto buscado, para elegir el duplicado.
     */
    public function searchDuplicates(Request $request): JsonResponse
    {
        $term = mb_strtolower(trim((string) $request->query('q')));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return response()->json(
            Customer::query()
                ->when($request->query('except'), fn ($query, $id) => $query->where('id', '!=', $id))
                ->where(fn ($query) => $query->whereRaw('LOWER(business_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(fantasy_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhere('tax_id', 'LIKE', $like)
                    ->orWhere('dni', 'LIKE', $like))
                ->orderBy('business_name')->limit(8)->get(['id', 'business_name', 'tax_id', 'dni', 'email'])
                ->map(fn (Customer $customer) => $customer->only(['id', 'business_name', 'tax_id', 'dni', 'email']))
                ->values()
        );
    }

    public function merge(Request $request, Customer $customer, CustomerMergeService $merges)
    {
        $data = $request->validate([
            'duplicate_id' => ['required', 'uuid', Rule::notIn([$customer->id]), Rule::exists('customers', 'id')->whereNull('deleted_at')],
        ], [
            'duplicate_id.required' => 'Elegí el cliente duplicado.',
            'duplicate_id.not_in' => 'No se puede unir un cliente consigo mismo.',
            'duplicate_id.exists' => 'Ese cliente no existe o ya fue unido.',
            'duplicate_id.uuid' => 'Ese cliente no existe o ya fue unido.',
        ]);

        try {
            $merges->merge($customer, Customer::query()->findOrFail($data['duplicate_id']));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('customers.show', $customer)->with('success', 'Clientes unidos: el historial de ambos quedó en esta ficha.');
    }

    public function unlinkUser(Customer $customer, CustomerLinkService $links)
    {
        $links->unlink($customer);

        return back()->with('success', 'Cliente desvinculado del usuario.');
    }

    public function exportExcel(Customer $customer)
    {
        [$sales, $summary] = $this->accountStatement($customer);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\AccountStatementExport($customer, $this->accountMovements($sales), $summary),
            $this->statementFilename($customer, 'xlsx')
        );
    }

    public function exportPdf(Customer $customer)
    {
        [$sales, $summary] = $this->accountStatement($customer);
        $movements = $this->accountMovements($sales);

        $pdf = \PDF::loadView('pdf.estado-cuenta', compact('customer', 'movements', 'summary'));

        return $pdf->download($this->statementFilename($customer, 'pdf'));
    }

    private function statementFilename(Customer $customer, string $extension): string
    {
        return 'estado-cuenta-'.(\Illuminate\Support\Str::slug($customer->business_name) ?: 'cliente').'.'.$extension;
    }

    /**
     * Estado de cuenta del cliente. Las ventas canceladas se listan (para
     * trazabilidad) pero se excluyen del saldo; su pago ya se acreditó al crédito.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array}
     */
    private function accountStatement(Customer $customer): array
    {
        $sales = $customer->sales()->with('payments')->orderByDesc('created_at')->get();

        $activeSales = $sales->reject(fn ($sale) => $sale->isCancelled());
        $totalSales = (float) $activeSales->sum('total');
        $totalPaid = (float) $activeSales->sum(fn ($sale) => $sale->payments->sum('amount'));

        $summary = [
            'total_sales' => $totalSales,
            'total_paid' => $totalPaid,
            'balance_due' => round($totalSales - $totalPaid, 2),
            'credit' => $customer->credit,
        ];

        return [$sales, $summary];
    }

    /**
     * Convierte las ventas del cliente en un libro de movimientos: cada venta es
     * un débito, cada pago un crédito, y la anulación de una venta cancelada
     * compensa el saldo que quedaba vivo (lo cobrado ya pasó al crédito del
     * cliente). El saldo acumulado de la última fila coincide con balance_due.
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\Sale>  $sales
     * @return \Illuminate\Support\Collection<int, array>
     */
    private function accountMovements($sales)
    {
        $movements = collect();

        foreach ($sales as $sale) {
            $reference = trim(sprintf(
                'Factura %s %04d-%08d',
                $sale->voucher_letter,
                (int) $sale->pos_number,
                (int) $sale->invoice_number
            ));

            $movements->push([
                'date' => optional($sale->date)->toDateString() ?? $sale->created_at->toDateString(),
                'sort_at' => $sale->created_at,
                'type' => 'sale',
                'description' => $reference,
                'sale_id' => $sale->id,
                'debit' => round((float) $sale->total, 2),
                'credit' => 0.0,
            ]);

            foreach ($sale->payments as $payment) {
                $movements->push([
                    'date' => optional($payment->payment_date)->toDateString() ?? $payment->created_at->toDateString(),
                    'sort_at' => $payment->created_at,
                    'type' => 'payment',
                    'description' => 'Pago — '.$payment->methodLabel(),
                    'sale_id' => $sale->id,
                    'debit' => 0.0,
                    'credit' => round((float) $payment->amount, 2),
                ]);
            }

            if ($sale->isCancelled()) {
                $paid = round((float) $sale->payments->sum('amount'), 2);

                $movements->push([
                    // No hay columna cancelled_at: updated_at es lo más cercano al momento de la anulación.
                    'date' => $sale->updated_at->toDateString(),
                    'sort_at' => $sale->updated_at,
                    'type' => 'cancellation',
                    'description' => 'Anulación '.$reference,
                    'sale_id' => $sale->id,
                    'debit' => 0.0,
                    'credit' => round((float) $sale->total - $paid, 2),
                ]);
            }
        }

        $balance = 0.0;

        return $movements
            ->sortBy([['date', 'asc'], ['sort_at', 'asc']])
            ->values()
            ->map(function (array $movement) use (&$balance) {
                $balance = round($balance + $movement['debit'] - $movement['credit'], 2);

                return [
                    'date' => $movement['date'],
                    'type' => $movement['type'],
                    'description' => $movement['description'],
                    'sale_id' => $movement['sale_id'],
                    'debit' => $movement['debit'],
                    'credit' => $movement['credit'],
                    'balance' => $balance,
                ];
            });
    }

    /**
     * Completa los datos fiscales de un cliente con lo que ARCA informa de su CUIT o DNI.
     */
    public function consultarCuit(Request $request, AfipService $afip): JsonResponse
    {
        $request->validate(['cuit' => 'required|string|max:13']);

        $result = $afip->consultarDatosFiscales($request->string('cuit')->toString());

        if (! ($result['success'] ?? false)) {
            return response()->json(['success' => false, 'error' => $result['error'] ?? 'No se encontraron datos para ese CUIT.'], 422);
        }

        $data = $result['data'];
        $state = filled($data['provincia'] ?? null)
            ? State::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($data['provincia'])])->first()
            : null;
        $city = $state && filled($data['localidad'] ?? null)
            ? City::query()->where('state_id', $state->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($data['localidad'])])->first()
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'business_name' => $data['razonsocial'] ?? '',
                'address' => $data['direccion'] ?? '',
                'zip_code' => $data['codigopostal'] ?? '',
                'tax_status' => $data['condicioniva'] ?? '',
                'state_id' => $state?->id,
                'city_id' => $city?->id,
            ],
        ]);
    }

    private function rules(Request $request, ?Customer $customer = null): array
    {
        return [
            'business_name' => 'required|string|max:255',
            'person_type' => 'required|in:fisica,juridica',
            'tax_id' => [$request->person_type === 'juridica' ? 'required' : 'nullable', 'string', 'max:13', $this->uniqueAmongCustomers('tax_id', $customer)],
            'dni' => [$request->person_type === 'fisica' ? 'required' : 'nullable', 'string', 'max:8', $this->uniqueAmongCustomers('dni', $customer)],
            'tax_status' => ['required', Rule::in(Customer::TAX_STATUSES)],
            'fantasy_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'cellphone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
            'zip_code' => 'nullable|string|max:10',
            'city_id' => 'nullable|exists:cities,id',
            'state_id' => 'nullable|exists:states,id',
            'notes' => 'nullable|string',
            'active' => 'boolean',
        ];
    }

    /** El DNI o CUIT no puede repetirse entre clientes (los eliminados no cuentan). */
    private function uniqueAmongCustomers(string $column, ?Customer $customer): \Illuminate\Validation\Rules\Unique
    {
        return Rule::unique('customers', $column)->ignore($customer?->id)->whereNull('deleted_at');
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'tax_status.in' => 'Elegí una condición frente al IVA de la lista.',
            'dni.unique' => 'Ya hay un cliente con ese DNI.',
            'tax_id.unique' => 'Ya hay un cliente con ese CUIT.',
        ];
    }
}
