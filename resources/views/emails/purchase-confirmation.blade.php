<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Recibimos tu compra</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;overflow:hidden;">
    <tr>
        <td style="background:{{ $color }};padding:20px 24px;color:#ffffff;font-size:20px;font-weight:bold;">{{ $companyName }}</td>
    </tr>
    <tr>
        <td style="padding:24px;">
            <h1 style="margin:0 0 8px;font-size:20px;">Recibimos tu compra</h1>
            <p style="margin:0 0 16px;color:#52525b;">
                Hola {{ $sale->customer?->business_name }}, tu pago fue aprobado el {{ $sale->date?->format('d/m/Y') }}. Tu pedido queda en preparación.
            </p>

            <table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
                <tr style="border-bottom:1px solid #e4e4e7;color:#71717a;text-align:left;">
                    <th align="left">Artículo</th>
                    <th align="right">Cant.</th>
                    <th align="right">Subtotal</th>
                </tr>
                @foreach ($sale->products as $product)
                    <tr style="border-bottom:1px solid #f4f4f5;">
                        <td>{{ $product->pivot->name }}</td>
                        <td align="right">{{ rtrim(rtrim(number_format((float) $product->pivot->quantity, 2, ',', '.'), '0'), ',') }}</td>
                        <td align="right">$ {{ number_format((float) $product->pivot->subtotal, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="2" align="right" style="padding-top:12px;font-weight:bold;">Total</td>
                    <td align="right" style="padding-top:12px;font-weight:bold;">$ {{ number_format((float) $sale->total, 2, ',', '.') }}</td>
                </tr>
            </table>

            @if ($sale->cae)
                <p style="margin:20px 0 0;font-size:13px;color:#52525b;">
                    Factura {{ $sale->voucher_letter }} {{ sprintf('%04d-%08d', $sale->pos_number, $sale->invoice_number) }} · CAE {{ $sale->cae }}
                </p>
            @endif

            <p style="margin:24px 0 0;">
                <a href="{{ route('user.purchases') }}" style="display:inline-block;background:{{ $color }};color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-weight:bold;">Ver mis compras</a>
            </p>
        </td>
    </tr>
</table>
</body>
</html>
