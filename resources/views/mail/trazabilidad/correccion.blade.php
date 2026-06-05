<x-mail::message>
# Corrección del troquel {{ $correction->pickup?->code }}

Se aprobó una corrección sobre la recolección en **{{ $correction->pickup?->sucursal?->alias }}**.

- **Campo:** {{ $correction->field_corrected }}
- **Valor anterior:** {{ $correction->old_value }}
- **Valor corregido:** {{ $correction->new_value }}

Adjuntamos el troquel original y el comprobante de corrección. El original permanece
inmutable; la corrección es un comprobante adicional encadenado.

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
