# ADR-0001: Stack tecnológico — Laravel 12 + Vue 3 + MySQL

- **Estado:** Aceptada
- **Fecha:** 2026-05-15
- **Decisores:** PM Matrice + Tech Lead Matrice

## Contexto

El proyecto SANA requiere stack para una plataforma SaaS multi-tenant. El brief original (PDF v1.0 abr-2026) sugería un stack diferente: Next.js 14 + Node/Fastify o Python/FastAPI + PostgreSQL + AWS. Sin embargo:

- Matrice ya tiene proyectos vigentes (referencia: Defensoria ACARA) con stack consolidado Laravel + Vue 3 + MySQL.
- El equipo Matrice tiene experiencia y skills/CLAUDE.md establecidos para ese stack.
- El plazo del MVP es corto (S8: ~2 meses) y no admite curva de aprendizaje sobre stack nuevo.
- El cliente acordó consistencia con stack interno de Matrice (D1 confirmado).

## Opciones consideradas

**A. Stack del PDF: Next.js + Node/FastAPI + PostgreSQL + AWS**

- Pros: alineado con lo que el cliente posiblemente espera ver. Ecosistema más rico para IA (Python).
- Contras: Matrice tiene menos experiencia consolidada. Curva de aprendizaje. Rehacer convenciones internas. Tiempo perdido en setup.

**B. Stack Matrice: Laravel 12 + Vue 3 + MySQL**

- Pros: experiencia interna, skills ya documentadas, convenciones probadas en Defensoria. Velocidad de arranque alta. Auth (Sanctum) + permisos (Spatie) sin reinvento.
- Contras: percepción si el cliente esperaba ver Next.js / Python en la demo. PHP en backend puede ser visto como "menos moderno" en pitch a inversores.

**C. Stack híbrido (back Laravel + front Next.js)**

- Pros: marketing-friendly (Next en la demo).
- Contras: duplica configuración, complica auth cookie-based (Sanctum asume SPA tradicional, no SSR), dos stacks en un proyecto chico.

## Decisión

**Opción B**: Laravel 12 + Vue 3 + MySQL.

Justificación: en un MVP de 2 meses, la velocidad de arranque pesa más que la percepción de stack. Si el cliente exige Next.js para la demo, se hace una skin de presentación; el motor real va en Laravel.

## Consecuencias

- Reusamos directamente el conocimiento de Defensoria: estructura de carpetas, convenciones de servicios, patrones de testing.
- La capa de IA (LLM para asistir manifiestos) va a consumir la API de Anthropic/OpenAI desde Laravel — sin Python intermedio. Esto restringe lo que es viable en IA "pesada" (vision, embeddings, RAG complejo), pero es consistente con que esos features no son del MVP.
- Si en fase 2 se requiere stack Python para ML, se evaluará un servicio aparte con su propio repo y ADR.
- El frontend usa Vue 3, no Next.js. Esto desalinea con el slide del PDF; aceptado.

## Referencias

- `CLAUDE.md` raíz back y front de SANA.
- Defensoria ACARA backend / frontend como referencia de stack consolidado.
- Supuesto S3 (`docs/00-descubrir/supuestos.md`).
