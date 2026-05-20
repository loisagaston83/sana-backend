# Stakeholders

## Núcleo de decisión

| Rol | Persona | Qué decide | Cómo se comunica |
|---|---|---|---|
| Sponsor / Decisor de negocio | Pablo Passaglia | Alcance, prioridades, branding, audiencias. Decisor único de scope. | Reuniones presenciales / virtuales |
| Administración / Legal societario | Walter | Estado societario, balances, IGJ, contratos formales | Escribana y contador |
| Tech Lead / Dev | (vos) | Stack, ADRs, arquitectura, implementación | PRs, ADRs en repo |

## Equipo de desarrollo

| Rol | Estado |
|---|---|
| Dev + Claude Code | Confirmado (vos) |
| Especialista regulatorio | Sin confirmar (P7) |

## Externos / Aliados estratégicos

| Actor | Rol | Estado |
|---|---|---|
| Grupo Iraola | Posible inversor / aliado | Negociación activa |
| Hospital Posadas | Cliente potencial (licitación) | Pliego en revisión |

## Mapa de poder

- **Quien firma el alcance:** Pablo. Confirmar formalmente (P2).
- **Quien firma decisiones técnicas:** dev, via ADRs en repo.
- **Quien firma temas societarios:** Walter + escribana, fuera del repo.

## Reglas de comunicación

- Output a cliente externo (Iraola, Posadas) requiere revisión humana antes de salir.
- Datos personales de clientes finales requieren enmascarado.
- Contratos y NDAs no se procesan sin autorización del responsable.
