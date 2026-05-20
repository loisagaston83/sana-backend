# Deploy

> **Estado:** Placeholder. Se completa cuando se defina infra.

Pendiente:

- Decisión de infra (P10 en `preguntas-abiertas.md`).
- Configuración de Bitbucket Pipelines.
- Variables de entorno por ambiente (dev, staging, prod).
- Procedimiento de release y rollback.

Una vez definido el target de infra y el pipeline, este archivo describe:

- **Pre-requisitos** (cuentas, accesos, secretos configurados).
- **Pipeline CI/CD** (qué corre en cada paso de Bitbucket Pipelines).
- **Variables de entorno** por ambiente.
- **Procedimiento de release** (tag, deploy, smoke tests).
- **Rollback** (cómo revertir si algo sale mal).
- **Health checks** (qué endpoints chequear post-deploy).
