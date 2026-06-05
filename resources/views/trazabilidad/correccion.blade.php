<!DOCTYPE html>
{{-- PDF hijo de corrección (SANA-4, F4). Encadenado al troquel original: lo referencia
     por su código TRQ. CSS compatible con DomPDF (ADR-0027). El original queda intacto;
     este PDF es adicional, no un reemplazo. --}}
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; }
        th { background: #f2f2f2; }
    </style>
</head>
<body>
    <h1>Corrección de troquel</h1>
    <p class="muted">Comprobante de corrección encadenado al troquel original. El original permanece inmutable.</p>

    <table>
        <tr><th>Troquel original</th><td>{{ $correction->pickup?->code }}</td></tr>
        <tr><th>Generador</th><td>{{ $correction->pickup?->sucursal?->generator?->business_name }}</td></tr>
        <tr><th>Campo corregido</th><td>{{ $correction->field_corrected }}</td></tr>
        <tr><th>Valor anterior</th><td>{{ $correction->old_value }}</td></tr>
        <tr><th>Valor corregido</th><td>{{ $correction->new_value }}</td></tr>
        <tr><th>Motivo</th><td>{{ $correction->reason }}</td></tr>
        <tr><th>Registró</th><td>{{ $correction->requestedBy?->name }}</td></tr>
        <tr><th>Aprobó</th><td>{{ $correction->approvedBy?->name }}</td></tr>
        <tr><th>Aprobada</th><td>{{ optional($correction->approved_at)->toIso8601String() }}</td></tr>
    </table>
</body>
</html>
