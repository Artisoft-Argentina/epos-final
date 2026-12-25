<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Factura {{ $number }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;overflow:hidden;">
    <tr>
        <td style="padding:20px 24px;font-size:20px;font-weight:bold;">{{ $companyName }}</td>
    </tr>
    <tr>
        <td style="padding:0 24px 24px;">
            <p style="margin:0 0 16px;">Hola {{ $sale->customer?->business_name }}, te enviamos la factura {{ $sale->voucher_letter }} {{ $number }} por $ {{ number_format((float) $sale->total, 2, ',', '.') }}. La encontrás adjunta en PDF.</p>
            @if ($sale->cae)
                <p style="margin:0;font-size:13px;color:#52525b;">CAE {{ $sale->cae }}</p>
            @endif
        </td>
    </tr>
</table>
</body>
</html>
