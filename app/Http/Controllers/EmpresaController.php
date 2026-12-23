<?php

namespace App\Http\Controllers;

use App\Models\PointOfSale;
use App\Models\Setting;
use App\Models\Warehouse;
use App\Services\Afip\CertificateService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

class EmpresaController extends Controller
{
    public function index()
    {
        $empresa = Setting::first() ?? new Setting;

        return Inertia::render('Empresa/Index', [
            'empresa' => $empresa,
            'warehouses' => Warehouse::active()->orderBy('is_default', 'desc')->orderBy('name')->get(['id', 'name', 'is_default']),
            'puntosVenta' => PointOfSale::active()->orderBy('is_default', 'desc')->orderBy('pos_number')->get(['id', 'name', 'pos_number', 'is_default']),
        ]);
    }

    public function store(Request $request, CertificateService $certificates)
    {
        $validated = $request->validate([
            'tax_id' => 'nullable|integer',
            'business_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'zip_code' => 'nullable|integer',
            'city_id' => 'nullable|exists:cities,id',
            'state_id' => 'nullable|exists:states,id',
            'tax_status' => 'nullable|string|max:255',
            'gross_income_tax' => 'nullable|string|max:255',
            'activity_start_date' => 'nullable|string|max:255',
            'pos_number' => 'nullable|integer',
            'afip_environment' => 'nullable|in:homologacion,production',
            'trade_name' => 'nullable|string|max:255',
            'commercial_address' => 'nullable|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'logo' => 'nullable|image|max:2048',
            'cert_file' => 'nullable|required_with:key_file|file|max:64',
            'key_file' => 'nullable|required_with:cert_file|file|max:64',
            'default_ecommerce_warehouse_id' => 'nullable|exists:warehouses,id',
            'default_ecommerce_point_of_sale_id' => 'nullable|exists:points_of_sale,id',
            'shop_primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'shop_accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'auto_invoice_online' => 'nullable|boolean',
        ], [
            'shop_primary_color.regex' => 'El color tiene que ser un código como #0B7D6E.',
            'shop_accent_color.regex' => 'El color tiene que ser un código como #0B7D6E.',
        ]);

        $data = collect($validated)->except(['logo', 'cert_file', 'key_file'])->all();

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        if ($request->hasFile('cert_file')) {
            try {
                $certificates->installPair($request->file('cert_file')->get(), $request->file('key_file')->get());
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['cert_file' => $e->getMessage()]);
            }
        }

        $empresa = Setting::first();

        if ($empresa) {
            $empresa->update($data);
        } else {
            Setting::create($data);
        }

        return redirect()->route('empresa.index')->with('success', 'Datos de empresa actualizados correctamente');
    }
}
