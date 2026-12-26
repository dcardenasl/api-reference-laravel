# api-reference-laravel: Tareas

Contiene las colas activas y las colas preparadas para versiones planificadas. Lo completado vive en [ARCHIVES.md](ARCHIVES.md).
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md).

## Siguiente paso

Preparar el plan de la versión v0.1 en `docs/plan/`.

## Cola activa

Aún no hay una versión en curso.

### v0.1: referencia Laravel

- [ ] **LV-9: Documentos públicos.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-8. Archivos: `README.md`, `LICENSE`, `SECURITY.md`, `CONTRIBUTING.md`, `docs/adr/`, `tests/`. Aceptación: (1) README, in English, runs the API from a clean clone: PHP 8.5, composer, compose, migrate, A.7 variables, server, worker, gate and conformance. Pruebas: `sh scripts/check.sh one tests/Unit/ReadmeTest.php`. (2) LICENSE is MIT, SECURITY.md and CONTRIBUTING.md exist, and docs/adr records the layer rule, the queue, token design and strict validation. Pruebas: `sh scripts/check.sh one tests/Unit/PublicDocsTest.php`. → `docs: add readme decisions license and community files [LV-9]`
- [ ] **LV-8: Conformidad y entorno local.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-5, LV-7. Archivos: `compose.yaml`, `scripts/`, `tests/`. Aceptación: (1) compose.yaml starts PostgreSQL 19 with the database, user and port of the documented DATABASE_URL, the API on FrankenPHP and a worker. Pruebas: `sh scripts/check.sh one tests/Unit/ComposeTest.php`. (2) scripts/conformance.sh takes the spec path, migrates, starts server and worker, runs `sh conformance/run.sh "$BASE_URL"` there unchanged, stops both and keeps its exit code. Tests must not need kill. Pruebas: `sh scripts/check.sh one tests/Unit/ConformanceScriptTest.php`. → `test: add local environment and conformance runner [LV-8]`
- [ ] **LV-10: Precisión de occurred_at.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-4. Archivos: `app/Features/Audit/`, `tests/`. Aceptación: (1) occurred_at is returned in UTC with its stored microseconds, so filtering with from and to equal to returned values includes those entries. Add an integration test for that. Pruebas: `sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php`. → `fix(audit): keep microseconds in occurred_at [LV-10]`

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
