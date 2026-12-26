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
- [ ] **LV-3: Autenticación y admin inicial.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-2. Archivos: `app/Features/Auth`, `routes/`, `tests/`. Aceptación: (1) login returns both tokens; bad, unknown or inactive credentials give the same 401 with WWW-Authenticate Bearer; only health, login and refresh are public; logout needs a token. Pruebas: `sh scripts/check.sh one tests/Unit/Auth/AuthHttpTest.php`. (2) refresh locks the token row and rotates it, reuse revokes the family and the revocation is committed; only the SHA-256 is stored; HS256 with firebase/php-jwt; argon2id. Pruebas: `sh scripts/check.sh one tests/Unit/Auth/AuthServiceTest.php`. (3) With no users an idempotent command or boot step creates the admin from ADMIN_EMAIL and ADMIN_PASSWORD. Pruebas: `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`. → `feat(auth): add jwt login refresh rotation and logout [LV-3]`
- [ ] **LV-4: Auditoría.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-3. Archivos: `app/Features/Audit`, `routes/`, `tests/`. Aceptación: (1) An audit service records create, update and delete inside the caller's transaction, with actor and changes, never a password; it exposes the method other features call. Pruebas: `sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php`. (2) The two read operations follow A.6, admin only, with filters and paging; there are no write routes. Pruebas: `sh scripts/check.sh one tests/Unit/Audit/AuditHttpTest.php`. → `feat(audit): add the append only audit log [LV-4]`
- [ ] **LV-6: Categorías y productos.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-4. Archivos: `app/Features/Category`, `app/Features/Product`, `routes/`, `tests/`. Aceptación: (1) The five category operations follow A.6, 409 on duplicate name or delete with products, audited. Pruebas: `sh scripts/check.sh one tests/Unit/Category/CategoryTest.php`. (2) The five product operations follow A.6 with filters, sort and search, 409 on duplicate sku, 422 unknown_reference for a missing category and invalid_format for a non UUID, audited. Pruebas: `sh scripts/check.sh one tests/Unit/Product/ProductTest.php`. (3) Add tests/Integration/CatalogRaceTest.php: concurrent same sku gives one 201, and delete against product create in both orders, forced with table locks. Pruebas: `sh scripts/check.sh one tests/Unit/Product/ProductServiceTest.php`. → `feat(catalog): add categories and products [LV-6]`
- [ ] **LV-7: Exportación y worker.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-6. Archivos: `app/Features/Export`, `routes/`, `tests/`. Aceptación: (1) POST products/exports answers 202 with Location; a job is visible only to its owner or an admin; result is 409 until succeeded. Pruebas: `sh scripts/check.sh one tests/Unit/Export/ExportHttpTest.php`. (2) A Laravel queue job, dispatched after commit, pages products by (created_at, id), not offset, and fails stale running jobs. Add tests/Integration/ExportTest.php with 1000 products and a worker restart. Pruebas: `sh scripts/check.sh one tests/Unit/Export/ExportJobTest.php`. (3) CSV follows RFC 4180 and A.6, prefixing text starting with = + - @ tab or CR with a single quote. Pruebas: `sh scripts/check.sh one tests/Unit/Export/CsvTest.php`. → `feat(export): add asynchronous product export [LV-7]`
- [ ] **LV-9: Documentos públicos.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-8. Archivos: `README.md`, `LICENSE`, `SECURITY.md`, `CONTRIBUTING.md`, `docs/adr/`, `tests/`. Aceptación: (1) README, in English, runs the API from a clean clone: PHP 8.5, composer, compose, migrate, A.7 variables, server, worker, gate and conformance. Pruebas: `sh scripts/check.sh one tests/Unit/ReadmeTest.php`. (2) LICENSE is MIT, SECURITY.md and CONTRIBUTING.md exist, and docs/adr records the layer rule, the queue, token design and strict validation. Pruebas: `sh scripts/check.sh one tests/Unit/PublicDocsTest.php`. → `docs: add readme decisions license and community files [LV-9]`
- [ ] **LV-5: Usuarios, perfil y último admin.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-4. Archivos: `app/Features/User`, `routes/`, `tests/`. Aceptación: (1) Admin user operations follow A.6: no self demote, disable or delete; 409 rather than leave no active admin, locking admin rows FOR NO KEY UPDATE; writes are audited. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserServiceTest.php`. (2) users/me reads and updates the profile; role, email or active are unknown fields; wrong current_password is 422; users get 403 on admin routes. Add tests/Integration/LastAdminTest.php with two mutual demotions. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`. → `feat(user): add user management and own profile [LV-5]`
- [ ] **LV-8: Conformidad y entorno local.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-5, LV-7. Archivos: `compose.yaml`, `scripts/`, `tests/`. Aceptación: (1) compose.yaml starts PostgreSQL 19 with the database, user and port of the documented DATABASE_URL, the API on FrankenPHP and a worker. Pruebas: `sh scripts/check.sh one tests/Unit/ComposeTest.php`. (2) scripts/conformance.sh takes the spec path, migrates, starts server and worker, runs `sh conformance/run.sh "$BASE_URL"` there unchanged, stops both and keeps its exit code. Tests must not need kill. Pruebas: `sh scripts/check.sh one tests/Unit/ConformanceScriptTest.php`. → `test: add local environment and conformance runner [LV-8]`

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
