# ADR-0008: Modelo de desarrollo — dev + Claude Code sobre andamio DDE

- **Estado:** Aceptada
- **Fecha:** 2026-05-19
- **Decisores:** Tech Lead + PM

## Contexto

El equipo de desarrollo es un solo dev humano asistido por Claude Code. No hay equipo distribuido ni reuniones de sincronización entre humanos. El código lo genera Claude Code leyendo los artefactos del andamio DDE (CLAUDE.md, skills, ADRs, flujos, modelo de datos).

## Decisión

**Modelo: dev (1 persona) + Claude Code, half-time (~20 hs/sem).**

Esta conversación (Claude.ai) para discovery y diseño. Claude Code en terminal para ejecución sprint a sprint.

## Cómo funciona

```
Esta conversación (Claude.ai)          Claude Code (en terminal del dev)
─────────────────────────────          ────────────────────────────────
Diseño el ADR de la feature     →      Lee el ADR
Defino el contrato de API       →      Implementa los endpoints
Defino el flujo en docs/        →      Implementa los componentes Vue
Reviso edge cases               →      Corre los tests
Apruebo el output               →      Commitea al repo
```

El dev es el nexo entre las dos instancias. Esta conversación produce artefactos de diseño; Claude Code los consume para generar código.

## Consecuencias

- El andamio DDE (CLAUDE.md, skills, ADRs) es **infraestructura crítica**, no documentación opcional. Sin él, Claude Code no tiene contexto y el multiplicador IA cae.
- Claude Code debe cargar `CLAUDE.md` + skill relevante al inicio de cada sesión.
- Cada tarea para Claude Code debe referenciar: ADR relevante + flujo de la feature + entidades del data-model afectadas.
- Tests automáticos son obligatorios (no hay QA externo). Todo endpoint que cambia estado del sistema tiene test feature. Todo composable de permisos tiene test unitario.
- QA: el dev hace smoke testing antes de cada merge a `develop`. Tests automáticos como red de seguridad.
- SLA: 95% uptime mensual. Monitoreo con UptimeRobot.
- Plazo: half-time. Target demo Iraola mes 3-4, MVP completo mes 6-7.

## Lo que Claude Code NO hace

- No resuelve ambigüedades de dominio: si el flujo no está documentado, frena y pide al dev que lo documente primero.
- No decide sobre preguntas abiertas (P1-P59): esas son decisiones humanas.
- No hace deploy a producción sin instrucción explícita del dev.

## Referencias

- Supuestos S31 (Claude Code lee andamio), S32 (tests obligatorios).
- D61, D62, D63, D64 en inventario de decisiones.
