# ADR-0009: Capa de agentes IA — diseño anticipado para V2

## Estado
Aceptada

## Contexto
El MVP de SANA se construye como monolito modular Laravel sin agentes IA. Sin embargo, la visión a mediano plazo incluye un orquestador con tres subagentes especializados (Trazabilidad, Logística, Reportes Regulatorios) que operarán sobre los datos que el MVP ya captura.

Diseñar la arquitectura de agentes durante el MVP tiene dos beneficios:
1. Asegura que los límites de módulo en Laravel faciliten la extracción futura de agentes
2. Documenta los contratos de comunicación entre agentes antes de que el equipo cambie

## Decisión
Documentar la arquitectura completa de agentes bajo `docs/01-disenar/agentes/` como diseño anticipado. No implementar ningún componente de agentes en el MVP. No introducir Redis, BullMQ, ni vector stores hasta V2.

## Consecuencias
- Los Services de Laravel del MVP deben respetar los límites de dominio que los futuros agentes van a necesitar (Trazabilidad, Logística, Reportes como namespaces separados)
- El modelo de datos Pickup-céntrico (ADR-0004) se mantiene; la relación Pickup → Lote se documenta como mapeo futuro
- Cualquier decisión de V2 que contradiga este ADR requiere un ADR nuevo que lo superseda
