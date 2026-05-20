# Contratos de API

Especificaciones OpenAPI / contratos formales de la API SANA.

## Cuándo va acá vs en `flujos/`

- **CRUD simple** (lista, ver, crear, editar, eliminar entidad estándar): descripción breve en `flujos/<feature>.md`, no requiere archivo separado.
- **Endpoints con lógica compleja** (workflow, side effects, varias precondiciones): vale la pena documentar en OpenAPI acá.
- **Endpoints consumidos por terceros** (futuras integraciones): obligatorio OpenAPI.
- **Endpoints versionados** (`/api/v2/...`): obligatorio OpenAPI con el contrato congelado.

## Generación automática

El proyecto usa `darkaonline/l5-swagger`. La documentación generada desde anotaciones del código vive en `/api/documentation` (servida por Laravel).

Lo de esta carpeta es la documentación **declarativa** (escrita primero, código después) para endpoints donde el contrato necesita acordarse con un consumidor antes de codear.

A poblar a medida que se diseñen los endpoints.
