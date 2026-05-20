# Riesgos

Priorizados por impacto de negocio. Probabilidad: Baja/Media/Alta. Impacto: Bajo/Medio/Alto.

## Top 3 (vigilar permanentemente)

| ID | Riesgo | Prob | Imp | Mitigación | Dueño |
|---|---|---|---|---|---|
| R5 | Cambio frecuente de dirección estratégica (4 reuniones con énfasis distintos) | Alta | Alto | Sprints quincenales con demo + decisión continuar/pivotar; brief firmado por escrito | PM / Pablo |
| R1 | Alcance fantasma: el PDF promete features que el MVP no puede entregar | Alta | Alto | MoSCoW explícito; congelar alcance MVP por escrito antes de cualquier estimación firme | PM |
| R2 | Cliente = socio = pagador: límites borrosos entre decisión de negocio y de producto | Alta | Alto | Designar único decisor con autoridad para cerrar scope (Pablo) | PM / Pablo |

## Otros riesgos

| ID | Riesgo | Prob | Imp | Mitigación | Estado |
|---|---|---|---|---|---|
| R3 | Confusión de marca: SANA + Matrix + Patotrack | Media | Medio | ADR explícito sobre branding, dominios, ownership del código | Vigente |
| R4 | Regulación multi-jurisdicción más compleja de lo documentada (3 niveles) | Alta | Medio | Reglas hardcoded por jurisdicción en MVP; motor de compliance es fase 2 | Vigente |
| R6 | MVP demo-driven puede comprometer calidad si se quiere productivizar | Alta | Medio | Código evolucionable desde sprint 0; no recortar tests ni capas | Vigente |
| R7 | Cero datos de operación reales para validar UX y volumetría | Alta | Medio | Datos sintéticos plausibles; validación real con primer cliente operativo | Vigente |
| R8 | Datos sensibles potenciales (hospitales, pacientes indirecto) | Media | Alto | Trazabilidad no toca PII médica; validar qué entra al sistema | Vigente |
| R9 | SIMEL como dependencia/competidor | — | — | Cerrado: SANA no convive con SIMEL en MVP | Cerrado |
| R10 | CAA vencido bloquea operación regulatoria | Media | Medio | Replicar regla SIMEL: bloquear Route/Pickup con CAA vencido + alerta a 30 días | Vigente |
| R11 | Producto deliberadamente fuera del sistema oficial (SIMEL): si el gobierno aprieta cumplimiento, clientes de SANA quedan con doble carga | Baja | Alto | Modelo de datos alineado a SIMEL para que integración futura sea trivial; advertir a Pablo | Vigente |
| R12 | Conflictos de sincronización offline: dos dispositivos capturan la misma recolección | Baja | Medio | UUID generado en cliente + endpoints idempotentes; improbable pero hay que diseñar el manejo | Vigente |

## Historial

- 2026-05-15: R1-R8 (triage inicial).
- 2026-05-16: R9 cerrado; R10 agregado (Miro SIMEL).
- 2026-05-19: R11 agregado (implicancia SIMEL como competidor); R12 agregado (offline sync).
