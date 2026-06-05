# ADR-0027: Librería de generación de PDF del troquel — barryvdh/laravel-dompdf

- **Estado:** Propuesta
- **Fecha:** 2026-06-04
- **Decisores:** Gastón (dev) + IA arquitecto (diseño SANA-4)

## Contexto

El troquel digital (flujo F5) es un **PDF inmutable con valor legal**: se genera en el job
`GenerateTroquelJob` a partir de una plantilla Blade renderizada a HTML, se le calcula **hash SHA-256**
(S29), se sube a **S3** con URL firmada y se envía por email al `GeneratorResponsible` que firmó. El job
corre sobre `QUEUE_CONNECTION=database` (sin Redis en MVP) y reintenta hasta 3 veces ante fallo.

La librería que convierte HTML→PDF **no está en la lista de dependencias del Art. I** de la constitución.
La regla "no agregar dependencias sin un ADR" exige este artefacto antes de implementar F5. El resto de
SANA-4 (datos, sync idempotente, F1) **no depende** de esta decisión; sólo F5.

Restricciones que pesan en la elección:

- **Infra propia, MVP, sin Redis** (S33, Art. I): se valora minimizar binarios externos y servicios
  adicionales en el servidor de la cola.
- **El troquel es un documento estructurado y estable**, no un layout web complejo: tabla de ítems,
  datos del Pickup (GPS, timestamps, código TRQ), foto del contenedor e imagen de firma. No requiere CSS
  moderno (flexbox/grid avanzado) ni fidelidad pixel-perfect de navegador.
- El flujo F5 ya describe el pipeline como **"renderiza plantilla Blade a HTML → DomPDF convierte a
  PDF"** (líneas 350-351), y los gotchas nombran explícitamente "DomPDF crash" como modo de falla.

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. `barryvdh/laravel-dompdf`** (wrapper Laravel de dompdf, PHP puro) | Sin binarios externos ni Node/Chromium; instala con `composer require` y corre en cualquier worker de la cola; integración Blade directa; soporte de imágenes embebidas (foto + firma) suficiente para el troquel; el flujo F5 ya está escrito contra DomPDF | CSS limitado (subset HTML4/CSS2.1, sin flex/grid); render de HTML pesado es más lento; tipografías custom requieren registro manual |
| **B. `spatie/laravel-pdf`** (Browsershot → Puppeteer → Chromium headless) | Fidelidad pixel-perfect, CSS moderno completo; ideal para layouts web complejos | **Requiere Node + Chromium headless instalados en el servidor de la cola**; binario pesado y superficie de seguridad/mantenimiento mayor; contradice el espíritu MVP/infra mínima (S33); más puntos de falla en un job que ya reintenta |
| **C. `dompdf/dompdf` crudo** (sin wrapper Laravel) | Una dependencia menos (sin el wrapper) | Pierde la integración Blade/facade del wrapper; hay que cablear el render a mano; no aporta nada frente a A en este stack |

## Decisión

**Opción A — adoptar `barryvdh/laravel-dompdf` (línea `^3.x`, compatible con Laravel 12 / PHP 8.2+).**

El troquel es un comprobante estructurado de complejidad de layout baja; DomPDF en PHP puro lo cubre sin
introducir Chromium/Node en la infraestructura de la cola, que es justamente lo que el MVP con hosting
propio (S33) quiere evitar. El pipeline F5 ya está diseñado sobre DomPDF.

Implementación en F5 (referenciada, fuera del alcance de redacción de este ADR):

- `composer require barryvdh/laravel-dompdf:^3.0`.
- Plantilla Blade del troquel en `resources/views/trazabilidad/troquel.blade.php`.
- `GenerateTroquelJob` renderiza el Blade, genera el PDF con DomPDF, calcula SHA-256 sobre los **bytes
  finales** del PDF, sube a S3 y persiste `troquel_pdf_url` / `troquel_pdf_hash` / `troquel_code`.
- La **foto del contenedor** y la **imagen de firma** se embeben en el HTML (path local temporal o
  data-URI); evitar URLs remotas en el render para no acoplar la generación a la disponibilidad de red.
- Registrar la(s) tipografía(s) necesaria(s) si se usa una fuente fuera de las default de DomPDF.
- El **hash debe calcularse después** de generar el binario y **antes** de subir; el PDF de un Pickup ya
  emitido no se regenera (el TRQ se reusa en reintentos — F5 nota).

## Consecuencias

- **Dependencia:** nueva dependencia de producción (`barryvdh/laravel-dompdf` + transitiva `dompdf/dompdf`).
  Queda registrada en el Art. I vía este ADR; agregar a la lista de "Paquetes clave" del CLAUDE.md al
  aceptar.
- **Constitution Check:** cierra el único gate abierto del `plan.md` de SANA-4 (Art. I — librería de PDF).
  Desbloquea la implementación de F5.
- **Infra:** **cero binarios externos** en el worker de la cola. No se introduce Node ni Chromium.
- **Límites de layout:** la plantilla del troquel debe escribirse con CSS compatible con DomPDF
  (tablas/`float`, no flexbox/grid). Es una restricción de diseño de la plantilla, no un bloqueo.
- **Performance:** el render corre en un job asíncrono con reintentos; la latencia de DomPDF no afecta el
  tiempo de respuesta del sync (el troquel se emite después del 200 del sync).
- **Si en el futuro** el troquel necesitara layout pixel-perfect o CSS moderno (p. ej. rediseño con
  branding fuerte), se evaluaría migrar a `spatie/laravel-pdf` con un nuevo ADR que supersede a este.
- **Tests:** F5 debe testear que el job asigna el TRQ con lock pesimista, persiste hash + URL, y que un
  reintento **no** reasigna TRQ ni regenera el PDF de un Pickup ya emitido (gating del flujo §417).

## Referencias

- ADR-0006 (PWA offline-first), ADR-0007 (UUIDs cliente), ADR-0025 (acceso móvil HTTPS).
- Constitución Art. I (stack / deps), Art. V (reglas de negocio — troquel inmutable, PDF + email canales
  obligatorios), Art. VIII (Won't Have — sin firma AFIP/blockchain; sello = SHA-256 + timestamp).
- Supuesto S29 (sello por hash SHA-256 + timestamp del servidor), S33 (hosting propio AR).
- Flujo `docs/01-disenar/flujos/sana-4-pwa-recolector.md` §7 (F5 — generación del troquel).
- `plan.md` SANA-4 — Constitution Check (gate Art. I) y Complexity Tracking.
- Commit de implementación: (completar tras implementar F5 — `feat(trazabilidad): generate troquel PDF…`).
