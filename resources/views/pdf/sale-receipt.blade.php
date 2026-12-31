@php
    $money = fn ($amount) => '$ '.number_format((float) $amount, 2, ',', '.');
    $quantity = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $taxId = fn (?string $value) => $value ? preg_replace('/^(\d{2})(\d{8})(\d)$/', '$1-$2-$3', $value) : null;

    $voucher = $sale->voucher_letter.' '.str_pad((string) $sale->pos_number, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) $sale->invoice_number, 8, '0', STR_PAD_LEFT);
    $logo = $company?->logoDataUri();

    $companyName = $company?->trade_name ?: $company?->business_name;
    $companyAddress = collect([$company?->commercial_address ?: $company?->address, $company?->city?->name, $company?->state?->name])->filter()->implode(', ');
    $companyContact = collect([$company?->phone ? 'Tel. '.$company->phone : null, $company?->email])->filter()->implode('  ·  ');
    $companyFiscal = collect([$company?->tax_id ? 'CUIT '.$taxId($company->tax_id) : null, $company?->tax_status])->filter()->implode('  ·  ');

    $customer = $sale->customer;
    $customerName = $customer->business_name ?: $customer->fantasy_name;
    $customerDocument = $customer->tax_id ? 'CUIT '.$taxId($customer->tax_id) : ($customer->dni ? 'DNI '.$customer->dni : null);
    $customerAddress = collect([$customer->address, $customer->city?->name, $customer->state?->name])->filter()->implode(', ');

    $hasLineDiscount = $sale->products->contains(fn ($product) => (float) $product->pivot->discount > 0);
    $paid = $sale->total_paid;
    $balance = $sale->pending_balance;
    $isPaid = $balance <= 0;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recibo {{ $voucher }}</title>
    <style>
        @page { margin: 34px 38px 60px 38px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1f2937; line-height: 1.4; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .center { text-align: center; }
        .label { font-size: 8px; letter-spacing: 1px; text-transform: uppercase; color: #6b7280; }
        .rule { border: 0; border-top: 1px solid #e5e7eb; margin: 14px 0; }

        .logo { max-height: 54px; max-width: 150px; margin-bottom: 6px; }
        .company-name { font-size: 16px; font-weight: bold; color: #111827; }
        .tagline { font-size: 9px; font-style: italic; color: #6b7280; }
        .doc-title { font-size: 9px; letter-spacing: 2px; text-transform: uppercase; color: #6b7280; }
        .doc-number { font-size: 18px; font-weight: bold; color: #111827; margin: 2px 0 6px 0; }

        .items th { font-size: 8px; letter-spacing: 1px; text-transform: uppercase; color: #6b7280; text-align: left; padding: 6px 6px; border-bottom: 1px solid #111827; }
        .items td { padding: 6px 6px; border-bottom: 1px solid #f3f4f6; }
        .items .num { text-align: right; white-space: nowrap; }
        .items tr { page-break-inside: avoid; }

        .totals { width: 46%; margin-left: 54%; margin-top: 10px; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { border-top: 1px solid #111827; padding-top: 7px; font-size: 13px; font-weight: bold; color: #111827; }

        .payments th { font-size: 8px; letter-spacing: 1px; text-transform: uppercase; color: #6b7280; text-align: left; padding: 5px 6px; border-bottom: 1px solid #e5e7eb; }
        .payments td { padding: 5px 6px; border-bottom: 1px solid #f3f4f6; }
        .stamp { display: inline-block; border: 2px solid #15803d; color: #15803d; font-weight: bold; font-size: 13px; letter-spacing: 3px; padding: 3px 12px; }
        .balance { font-weight: bold; color: #b45309; }

        .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8px; color: #6b7280; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 6px; }
        .footer strong { color: #374151; }
    </style>
</head>
<body>
    <div class="footer">
        <strong>Documento no válido como factura</strong>
        @if ($sale->cae)
            <br>Factura electrónica N° {{ $voucher }} · CAE {{ $sale->cae }}@if ($sale->cae_expiration) · Vto. {{ $sale->cae_expiration->format('d/m/Y') }}@endif
        @endif
        <br>Emitido el {{ $issuedAt->format('d/m/Y H:i') }}
    </div>

    <table>
        <tr>
            <td style="width: 58%;">
                @if ($logo)
                    <img src="{{ $logo }}" class="logo" alt="">
                @endif
                <div class="company-name">{{ $companyName }}</div>
                @if ($company?->trade_name && $company?->business_name && $company->trade_name !== $company->business_name)
                    <div class="muted">{{ $company->business_name }}</div>
                @endif
                @if ($company?->tagline)
                    <div class="tagline">{{ $company->tagline }}</div>
                @endif
                <div style="margin-top: 6px;">
                    @if ($companyFiscal)<div>{{ $companyFiscal }}</div>@endif
                    @if ($companyAddress)<div class="muted">{{ $companyAddress }}</div>@endif
                    @if ($companyContact)<div class="muted">{{ $companyContact }}</div>@endif
                </div>
            </td>
            <td class="right" style="width: 42%;">
                <div class="doc-title">Comprobante de venta</div>
                <div class="doc-number">{{ $voucher }}</div>
                <div><span class="muted">Fecha</span> &nbsp;{{ $sale->date->format('d/m/Y') }}</div>
                @if ($sale->user)
                    <div><span class="muted">Vendedor</span> &nbsp;{{ $sale->user->name }}</div>
                @endif
                @if ($sale->sale_condition)
                    <div><span class="muted">Condición</span> &nbsp;{{ $sale->sale_condition->label() }}</div>
                @endif
            </td>
        </tr>
    </table>

    <hr class="rule">

    <div class="label">Cliente</div>
    <div style="font-size: 12px; font-weight: bold; color: #111827; margin-top: 2px;">{{ $customerName }}</div>
    @if ($customerDocument || $customer->tax_status)
        <div class="muted">{{ collect([$customerDocument, $customer->tax_status])->filter()->implode('  ·  ') }}</div>
    @endif
    @if ($customerAddress)
        <div class="muted">{{ $customerAddress }}</div>
    @endif

    <div style="height: 14px;"></div>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 13%;">Código</th>
                <th>Descripción</th>
                <th class="num" style="width: 9%; text-align: right;">Cant.</th>
                <th class="num" style="width: 15%; text-align: right;">Precio</th>
                @if ($hasLineDiscount)
                    <th class="num" style="width: 8%; text-align: right;">Dto.</th>
                @endif
                <th class="num" style="width: 16%; text-align: right;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->products as $product)
                <tr>
                    <td class="muted">{{ $product->pivot->sku ?: $product->sku }}</td>
                    <td>{{ $product->pivot->name ?: $product->name }}</td>
                    <td class="num">{{ $quantity($product->pivot->quantity) }}</td>
                    <td class="num">{{ $money($product->pivot->unit_price) }}</td>
                    @if ($hasLineDiscount)
                        <td class="num">{{ (float) $product->pivot->discount > 0 ? $quantity($product->pivot->discount).' %' : '' }}</td>
                    @endif
                    <td class="num">{{ $money($product->pivot->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="right">{{ $money($sale->subtotal) }}</td>
        </tr>
        @if ((float) $sale->surcharge > 0)
            <tr>
                <td class="muted">Recargo</td>
                <td class="right">{{ $money($sale->surcharge) }}</td>
            </tr>
        @endif
        @if ((float) $sale->additional_discount > 0)
            <tr>
                <td class="muted">Descuento</td>
                <td class="right">- {{ $money($sale->additional_discount) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total</td>
            <td class="right">{{ $money($sale->total) }}</td>
        </tr>
    </table>

    @if ($sale->payments->isNotEmpty())
        <div style="height: 18px;"></div>
        <div class="label" style="margin-bottom: 4px;">Pagos</div>
        <table class="payments">
            <thead>
                <tr>
                    <th style="width: 20%;">Fecha</th>
                    <th>Medio</th>
                    <th class="right" style="width: 22%; text-align: right;">Importe</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sale->payments->sortBy('payment_date') as $payment)
                    <tr>
                        <td>{{ $payment->payment_date?->format('d/m/Y') }}</td>
                        <td>{{ \App\Models\SalePayment::METHOD_LABELS[$payment->payment_method] ?? $payment->payment_method }}</td>
                        <td class="right">{{ $money($payment->amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table style="margin-top: 12px;">
        <tr>
            <td style="width: 54%; vertical-align: middle;">
                @if ($isPaid)
                    <span class="stamp">PAGADA</span>
                @endif
            </td>
            <td style="width: 46%;">
                <table>
                    <tr>
                        <td class="muted" style="padding: 3px 6px;">Pagado</td>
                        <td class="right" style="padding: 3px 6px;">{{ $money($paid) }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 3px 6px; font-weight: bold;">Saldo pendiente</td>
                        <td class="right {{ $isPaid ? '' : 'balance' }}" style="padding: 3px 6px; font-weight: bold;">{{ $money(max($balance, 0)) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
