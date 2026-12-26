# api-reference-laravel: Tareas

Contiene las colas activas y las colas preparadas para versiones planificadas. Lo completado vive en [ARCHIVES.md](ARCHIVES.md).
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md).

## Siguiente paso

Preparar el plan de la versión v0.1 en `docs/plan/`.

## Cola activa

Aún no hay una versión en curso.

### v0.1: referencia Laravel

- [ ] **LV-1: Esquema, configuración y salud.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Archivos: `database/`, `app/`, `routes/`, `tests/`. Aceptación: (1) A migration creates the tables, checks and lower() unique indexes of reference-schema.sql, plus queue_jobs for the Laravel queue; DATABASE_URL configures the connection. Pruebas: `sh scripts/check.sh one tests/Unit/SchemaTest.php`. (2) GET /api/v1/health returns 200 {"status":"ok"} without token; a startup check rejects a JWT_SECRET under 32 characters; settings come from the A.7 variables. Add tests/Integration/HealthTest.php. Pruebas: `sh scripts/check.sh one tests/Unit/HealthTest.php`. → `feat: add database schema health and configuration [LV-1]`
- [ ] **LV-2: Errores, validación y listados.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-1. Archivos: `app/Common`, `bootstrap/`, `tests/`. Aceptación: (1) Every error is application/problem+json as A.2 (401, 403, 404, 405, 409, 422, 500 without internals). Pruebas: `sh scripts/check.sh one tests/Unit/ProblemDetailsTest.php`. (2) A base form request rejects unknown fields, wrong JSON types and invalid JSON, keeps blanks untrimmed, supports PATCH, and answers invalid_format to U+0000 in body or q. Pruebas: `sh scripts/check.sh one tests/Unit/StrictRequestTest.php`. (3) A list query helper implements pagination, sort and search of A.3, with links and meta. Pruebas: `sh scripts/check.sh one tests/Unit/ListQueryTest.php`. → `feat: add problem details strict validation and list queries [LV-2]`

## Versiones planificadas

Las versiones aprobadas cuyo plan está listo pueden tener una cola preparada aquí. No es ejecutable hasta que David apruebe iniciar la versión y se cumplan sus dependencias.

<!-- Formato de una cola:

### v0.1: <entrega>

Plan: docs/plan/<fecha>-v0.1-implementacion.md · ADR: docs/adr/0001-<tema>.md · Roadmap: ROADMAP.md

- [ ] **ABC-1: Título corto.** Depende de: nada. Casos: C1, C2. Archivos: src/...
      → feat(scope): subject in english
-->

## Gates externos abiertos

Verificaciones que no se pudieron ejecutar. Se cierran solo con evidencia escrita.
Se abren y cierran con `dcl gate`, nunca a mano.
Revisión en cada release con `dcl gate-report`.

(ninguno)

<!-- Formato de un gate:

- [ ] **V01-VERIFY: Qué falta verificar.** **Pendiente, sin evidencia:** motivo y cómo se cerrará.
-->
