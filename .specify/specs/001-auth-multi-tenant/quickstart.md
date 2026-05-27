# Quickstart — SANA-1 (flujo de validación end-to-end)

Flujo del **Administrativo** que valida la feature completa desde cero en entorno local.

---

## 1. Setup local

**Prerequisitos:**
- PHP 8.2+, Composer, MySQL corriendo con DB `sana` creada
- `.env` configurado con `DB_DATABASE=sana`, `APP_URL=http://sanaback.local`,
  `APP_FRONTEND_URL=http://sanafront.local`, `SANCTUM_STATEFUL_DOMAINS=sanafront.local`,
  `SESSION_DOMAIN=.sana.local`

```bash
# Instalar dependencias
composer install

# Resetear DB y correr todos los seeders
php artisan migrate:fresh --seed
```

---

## 2. Seeders que corren con `--seed`

| Seeder | Qué crea |
|---|---|
| `PermissionSeeder` | 5 roles del sistema + catálogo completo de permisos (idempotente, CA-G-09) |
| `OperatorSeeder` | Al menos 2 operadores: `Operador A` y `Operador B` (NC-8) |
| `SuperAdminSeeder` | Usuario `admin@sana.local` / `password` con rol `Administrativo` en `Operador A` |
| `ResidueTypeSeeder` | Catálogo de tipos de residuo (A, B, C + categorías) |

Verificar que corrieron sin errores:
```bash
php artisan migrate:fresh --seed
# Esperado: "Seeding complete."
```

---

## 3. Login + obtención de cookie Sanctum

```bash
# 3.1 Obtener CSRF token (cookie XSRF-TOKEN)
curl -c cookies.txt -b cookies.txt \
  http://sanaback.local/sanctum/csrf-cookie

# 3.2 Leer el token del archivo de cookies
XSRF=$(grep XSRF-TOKEN cookies.txt | awk '{print $NF}' | python3 -c "import sys,urllib.parse; print(urllib.parse.unquote(sys.stdin.read().strip()))")

# 3.3 Login
curl -c cookies.txt -b cookies.txt \
  -X POST http://sanaback.local/api/v1/login \
  -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF" \
  -d '{"email":"admin@sana.local","password":"password"}'
```

**Respuesta esperada (200):**
```json
{
  "data": {
    "uuid": "...",
    "name": "Super Admin",
    "email": "admin@sana.local",
    "status": "active",
    "operators_count": 1
  }
}
```
> La cookie de sesión queda guardada en `cookies.txt`. Todas las llamadas siguientes la usan.

---

## 4. GET /me/operators → seleccionar operador → header X-Operator-Id

```bash
# 4.1 Listar operadores del usuario
curl -c cookies.txt -b cookies.txt \
  http://sanaback.local/api/v1/me/operators \
  -H "X-XSRF-TOKEN: $XSRF"
```

**Respuesta esperada:**
```json
{
  "data": [
    {
      "uuid": "OPERADOR_A_UUID",
      "business_name": "Operador A S.A.",
      "caa_expired": false,
      "joined_at": "...",
      "status": "active"
    }
  ]
}
```

```bash
# 4.2 Guardar el UUID del operador para usarlo como header
OPERATOR_UUID="OPERADOR_A_UUID"
```

> Todos los requests del paso 5 en adelante llevan `X-Operator-Id: $OPERATOR_UUID`.

---

## 5. Alta de Generator con CAA

```bash
curl -c cookies.txt -b cookies.txt \
  -X POST http://sanaback.local/api/v1/generators \
  -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_UUID" \
  -d '{
    "business_name": "Hospital Ejemplo S.A.",
    "cuit": "30-71234567-4",
    "category": "hospital",
    "size": "large",
    "sector": "private",
    "caa_number": "CAA-2024-001",
    "caa_issued_at": "2024-01-01",
    "caa_expires_at": "2027-01-01"
  }'
```

**Respuesta esperada (201):**
```json
{
  "data": {
    "uuid": "GENERATOR_UUID",
    "business_name": "Hospital Ejemplo S.A.",
    "status": "prospect",
    ...
  }
}
```

> Guardar `GENERATOR_UUID` para los pasos siguientes.

---

## 6. Alta de Sucursal

```bash
curl -c cookies.txt -b cookies.txt \
  -X POST http://sanaback.local/api/v1/generators/$GENERATOR_UUID/sucursales \
  -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_UUID" \
  -d '{
    "alias": "Sede Central",
    "address_street": "Av. Corrientes",
    "address_number": "1234",
    "address_city": "CABA",
    "address_province": "Buenos Aires",
    "address_postal_code": "C1043",
    "latitude": -34.6037232,
    "longitude": -58.3815868,
    "jurisdiction": "caba"
  }'
```

**Respuesta esperada (201):**
```json
{
  "data": {
    "uuid": "SUCURSAL_UUID",
    "alias": "Sede Central",
    "active": true,
    ...
  }
}
```

> Guardar `SUCURSAL_UUID`.

---

## 7. Alta de Responsible

```bash
curl -c cookies.txt -b cookies.txt \
  -X POST http://sanaback.local/api/v1/sucursales/$SUCURSAL_UUID/responsibles \
  -H "Content-Type: application/json" \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_UUID" \
  -d '{
    "name": "María García",
    "dni": "28456789",
    "role": "Jefa de Residuos",
    "phone": "+54 11 1234-5678",
    "email": "mgarcia@hospital.com"
  }'
```

**Respuesta esperada (201):**
```json
{
  "data": {
    "uuid": "RESPONSIBLE_UUID",
    "name": "María García",
    "active": true,
    ...
  }
}
```

Con responsible activo + CAA vigente, activar el Generator:

```bash
curl -c cookies.txt -b cookies.txt \
  -X POST http://sanaback.local/api/v1/generators/$GENERATOR_UUID/activate \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_UUID"
```

**Respuesta esperada (200):**
```json
{
  "data": {
    "uuid": "GENERATOR_UUID",
    "status": "active",
    ...
  }
}
```

---

## 8. Verificación de aislamiento multi-tenant

Obtener el UUID del `Operador B` desde `GET /me/operators` (o del OperatorSeeder si el admin
no pertenece al Operador B — en ese caso usar otro usuario de prueba).

```bash
OPERATOR_B_UUID="OPERADOR_B_UUID"

# 8.1 Intentar listar generators del Operador A usando el header del Operador B
curl -c cookies.txt -b cookies.txt \
  http://sanaback.local/api/v1/generators \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_B_UUID"
```

**Resultado esperado (aislamiento correcto):**
- Si el usuario no pertenece al Operador B → **403** (`code: "operator_access_denied"`)
- Si el usuario sí pertenece al Operador B → **200** con lista vacía (ningún generator del
  Operador A visible, CA-G-01)

```bash
# 8.2 Intentar acceder directamente al generator del Operador A con header del Operador B
curl -c cookies.txt -b cookies.txt \
  http://sanaback.local/api/v1/generators/$GENERATOR_UUID \
  -H "X-XSRF-TOKEN: $XSRF" \
  -H "X-Operator-Id: $OPERATOR_B_UUID"
```

**Resultado esperado:** **404** (el generator existe pero no pertenece al Operador B — CA-G-01/07).

> Test aprobado si: el Generator del Operador A es invisible para cualquier request con
> `X-Operator-Id` del Operador B, independientemente de si el UUID es conocido.

---

## Checklist de validación completa

- [ ] `migrate:fresh --seed` sin errores
- [ ] Login con `admin@sana.local` devuelve 200 + cookie
- [ ] `GET /me/operators` devuelve el Operador A
- [ ] `POST /generators` crea Generator en `prospect` con `operator_id` del Operador A (no provisto en body)
- [ ] `POST /generators/{uuid}/sucursales` crea Sucursal con `operator_id` heredado del Generator
- [ ] `POST /sucursales/{uuid}/responsibles` crea Responsible con `operator_id` heredado de Sucursal
- [ ] `POST /generators/{uuid}/activate` con responsible activo + CAA vigente → `status: active`
- [ ] Request con `X-Operator-Id` del Operador B no ve datos del Operador A → 404 o lista vacía
- [ ] Request sin auth a endpoint protegido → 401
- [ ] Request con auth pero sin permiso correcto → 403
