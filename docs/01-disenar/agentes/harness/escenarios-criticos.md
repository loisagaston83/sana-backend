# Escenarios críticos — Agent harness V2

Escenarios mínimos que el agent harness debe cubrir cuando se construya V2. Formato Dado/Cuando/Entonces.

---

## Escenario 1 — Happy path completo

**Dado** un lote en estado "Generado" con QR válido, foto correcta, firma digital del generador y datos de GPS.

**Cuando** el chofer completa la recolección y sincroniza con el orquestador.

**Entonces** el orquestador recibe los dos eventos (RECOL_COMPLETADA de Logística + LOTE_TRANSFERIDO de Trazabilidad), avanza el estado a "Recolectado", y dispara MANIFIESTO_TRIGGER al Agente de Reportes. El manifiesto se genera en menos de 10 segundos.

---

## Escenario 2 — Discrepancia QR vs foto

**Dado** un lote con QR que declara "patogénico" y foto que muestra residuo punzante.

**Cuando** el Agente de Trazabilidad analiza la foto.

**Entonces** emite ALERTA_DISCREPANCIA con severidad "alta", el estado del lote NO avanza a "Recolectado", y el coordinador recibe notificación inmediata. La recolección queda bloqueada hasta resolución manual.

---

## Escenario 3 — Evento offline tardío

**Dado** que RECOL_COMPLETADA llega al orquestador pero LOTE_TRANSFERIDO llega 25 minutos después (chofer estuvo offline).

**Cuando** el orquestador espera el timeout configurado y finalmente recibe el segundo evento.

**Entonces** acepta el evento tardío, reconcilia el estado a "Recolectado", y mantiene el timestamp real (el del momento físico de la transferencia, no el de sincronización) como momento de la transferencia en el registro de auditoría.

---

## Escenario 4 — Certificado sin tratamiento cerrado

**Dado** un trigger de generación de certificado de tratamiento cuando el ciclo de tratamiento no está completo.

**Cuando** el orquestador recibe el trigger.

**Entonces** rechaza la generación, emite alerta al coordinador, y NO invoca al Agente de Reportes. El certificado no se genera ni parcialmente.

---

## Escenario 5 — Agente de Reportes sin datos completos

**Dado** un COMPLIANCE_CHECK para un período donde hay lotes sin disposición final registrada.

**Cuando** el Agente de Reportes procesa la solicitud.

**Entonces** el reporte indica explícitamente el incumplimiento con los lotes afectados listados, NO inventa el dato de disposición faltante, y emite ALERTA_VENCIMIENTO al coordinador si corresponde por fechas límite.
