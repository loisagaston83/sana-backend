<!DOCTYPE html>
{{-- Troquel digital (SANA-4, F5). CSS compatible con DomPDF (ADR-0027): tablas y
     estilos inline, sin flexbox/grid. La foto y la firma se embeben como data-URI o
     path local; nunca URLs remotas (no acoplar el render a la red). --}}
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; }
        th { background: #f2f2f2; }
        .code { font-size: 16px; font-weight: bold; }
        .sig { margin-top: 12px; }
    </style>
</head>
<body>
    <h1>Troquel digital de recolección</h1>
    <p class="code">{{ $pickup->code }}</p>
    <p class="muted">Comprobante con valor legal — sellado con hash SHA-256 + timestamp del servidor.</p>

    <table>
        <tr><th>Generador</th><td>{{ $pickup->sucursal?->generator?->business_name }}</td></tr>
        <tr><th>Sucursal</th><td>{{ $pickup->sucursal?->alias }}</td></tr>
        <tr><th>Responsable que firma</th><td>{{ $pickup->responsible?->name }}</td></tr>
        <tr><th>Llegada</th><td>{{ optional($pickup->arrived_at)->toIso8601String() }} ({{ $pickup->arrived_lat }}, {{ $pickup->arrived_lng }})</td></tr>
        <tr><th>Cierre</th><td>{{ optional($pickup->completed_at)->toIso8601String() }} ({{ $pickup->completed_lat }}, {{ $pickup->completed_lng }})</td></tr>
    </table>

    <table>
        <thead>
            <tr><th>Tipo de residuo</th><th>Bolsas</th><th>Peso declarado (kg)</th></tr>
        </thead>
        <tbody>
            @foreach ($pickup->items as $item)
                <tr>
                    <td>{{ $item->residueType?->code }} — {{ $item->residueType?->name }}</td>
                    <td>{{ $item->bag_count }}</td>
                    <td>{{ $item->declared_weight_kg }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($pickup->signature_data)
        <div class="sig">
            <strong>Firma del responsable:</strong><br>
            <img src="{{ $pickup->signature_data }}" alt="firma" style="max-height: 80px;">
        </div>
    @endif

    <p class="muted">Hash SHA-256: {{ $pickup->signature_hash }}</p>
</body>
</html>
