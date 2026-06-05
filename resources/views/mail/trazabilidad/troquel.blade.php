<x-mail::message>
# Troquel de recolección {{ $pickup->code }}

Se registró la recolección de residuos en **{{ $pickup->sucursal?->alias }}**.

Adjuntamos el troquel digital (comprobante con valor legal). También queda disponible
en el portal del Generador.

Gracias,<br>
{{ config('app.name') }}
</x-mail::message>
