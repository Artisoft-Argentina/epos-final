<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PointOfSale;
use App\Models\Product;
use App\Models\Quote;
use App\Services\QuoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class QuoteController extends Controller
{
    public function index()
    {
        return Inertia::render('Quotes/Index', [
            'presupuestos' => Quote::with(['customer', 'user'])->visibleTo(auth()->user())->latest()->paginate(10),
        ]);
    }

    public function create()
    {
        return Inertia::render('Quotes/Create', $this->formProps());
    }

    /**
     * Clientes y artículos (con el precio de la lista del mostrador) que usa el formulario de alta y de edición.
     *
     * @return array<string, mixed>
     */
    private function formProps(): array
    {
        return [
            'clientes' => Customer::all(),
            'articulos' => Product::with(['category', 'brand', 'priceLists'])->get()
                ->each(fn (Product $product) => $product->setAttribute('price', $product->sale_price)),
        ];
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('active', true)->whereNull('deleted_at')],
            'articulos' => 'required|array|min:1',
            'articulos.*.articulo_id' => 'required|exists:products,id',
            'articulos.*.cantidad' => 'required|integer|min:1',
            'articulos.*.precio' => 'required|numeric|min:0',
        ];
    }

    /**
     * Guarda las líneas del presupuesto y deja el subtotal y el total en la suma de sus importes.
     *
     * @param  array<int, array{articulo_id: string, cantidad: int|string, precio: float|int|string}>  $items
     */
    private function syncLines(Quote $quote, array $items): void
    {
        $subtotal = 0;

        foreach ($items as $item) {
            $product = Product::find($item['articulo_id']);
            $quantity = $item['cantidad'];
            $price = $item['precio'];
            $itemSubtotal = $quantity * $price;

            $quote->products()->attach($product->id, [
                'supplier_code' => $product->supplier_code,
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'quantity' => $quantity,
                'discount' => 0,
                'tax_rate' => $product->tax_rate,
                'unit_price' => $price,
                'subtotal' => $itemSubtotal,
            ]);

            $subtotal += $itemSubtotal;
        }

        $quote->update(['subtotal' => $subtotal, 'total' => $subtotal]);
    }

    public function store(Request $request)
    {
        $request->validate($this->rules());

        DB::transaction(function () use ($request) {
            $customer = Customer::find($request->customer_id);
            $posNumber = $this->lockQuoteCounter();

            $quote = Quote::create([
                'pos_number' => $posNumber,
                'voucher_letter' => 'P',
                'quote_number' => Quote::withTrashed()->max('quote_number') + 1,
                'tax_id' => $customer->tax_id ?? $customer->dni,
                'date' => now(),
                'discount' => 0,
                'surcharge' => 0,
                'subtotal' => 0,
                'total' => 0,
                'customer_id' => $request->customer_id,
                'user_id' => auth()->id(),
            ]);

            $this->syncLines($quote, $request->articulos);
        });

        return redirect()->route('quotes.index')->with('success', 'Presupuesto creado exitosamente');
    }

    /**
     * Los presupuestos comparten un solo contador: se bloquea siempre el punto de venta principal
     * hasta cerrar la transacción, para que dos altas simultáneas se turnen. Devuelve el número
     * del punto de venta del vendedor (o el principal) para dejarlo en el presupuesto.
     */
    private function lockQuoteCounter(): int
    {
        $default = PointOfSale::query()->lockForUpdate()->where('is_default', true)->first();
        $own = auth()->user()->pointOfSale ?? $default;

        return $own?->pos_number ?? 1;
    }

    public function show(Quote $quote)
    {
        $this->ensureVisible($quote);

        return Inertia::render('Quotes/Show', [
            'presupuesto' => $quote->load(['customer', 'user', 'products']),
        ]);
    }

    public function edit(Quote $quote)
    {
        $this->ensureEditable($quote);

        return Inertia::render('Quotes/Edit', [
            ...$this->formProps(),
            'presupuesto' => $quote->load('products'),
        ]);
    }

    public function update(Request $request, Quote $quote)
    {
        $this->ensureEditable($quote);
        $request->validate($this->rules());

        $edited = DB::transaction(function () use ($request, $quote) {
            $quote = Quote::lockForUpdate()->findOrFail($quote->id);

            if ($quote->sale_id) {
                return false;
            }

            $customer = Customer::find($request->customer_id);
            $quote->update(['customer_id' => $customer->id, 'tax_id' => $customer->tax_id ?? $customer->dni]);
            $quote->products()->detach();
            $this->syncLines($quote, $request->articulos);

            return true;
        });

        if (! $edited) {
            return redirect()->route('quotes.index')->with('error', 'El presupuesto ya se convirtió en venta y no se puede editar.');
        }

        return redirect()->route('quotes.index')->with('success', 'Presupuesto actualizado exitosamente');
    }

    public function destroy(Quote $quote)
    {
        $this->ensureVisible($quote);

        $quote->delete();

        return redirect()->route('quotes.index')->with('success', 'Presupuesto eliminado exitosamente');
    }

    public function convertToSale(Quote $quote, QuoteService $quoteService)
    {
        $this->ensureVisible($quote);

        try {
            $sale = $quoteService->convertToSale($quote, auth()->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('sales.show', $sale->id)
            ->with('success', "Presupuesto #{$quote->quote_number} convertido a Factura #{$sale->invoice_number} exitosamente");
    }

    /** Un presupuesto convertido en venta ya no se edita: lo que se acordó vive en la venta. */
    private function ensureEditable(Quote $quote): void
    {
        $this->ensureVisible($quote);

        abort_if($quote->sale_id, 403, 'El presupuesto ya se convirtió en venta y no se puede editar.');
    }

    /** Un vendedor no opera los presupuestos de otro vendedor. */
    private function ensureVisible(Quote $quote): void
    {
        abort_unless($quote->isVisibleTo(auth()->user()), 403, 'Solo podés operar tus presupuestos.');
    }
}
