# api-reference-laravel: Tareas

Contiene las colas activas y las colas preparadas para versiones planificadas. Lo completado vive en [ARCHIVES.md](ARCHIVES.md).
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md).

## Siguiente paso

Preparar el plan de la versión v0.1 en `docs/plan/`.

## Cola activa

Aún no hay una versión en curso.

### v0.1: referencia Laravel

- [ ] **LV-11: Arranque desde un clon limpio.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-10. Archivos: `compose.yaml`, `Dockerfile`, `.dockerignore`, `README.md`, `scripts/`, `tests/`. Aceptación: (1) The api service of compose.yaml and scripts/conformance.sh run `php artisan auth:bootstrap-admin` after migrating and before serving; README documents that step. Pruebas: `sh scripts/check.sh one tests/Unit/ConformanceScriptTest.php`. (2) compose.yaml builds from a Dockerfile file, not dockerfile_inline, which Compose 2.17 ignores. Pruebas: `sh scripts/check.sh one tests/Unit/ComposeTest.php`. (3) scripts/check.sh also runs pint --test in its default mode, and every file passes it. Tests must not need kill. Pruebas: `sh scripts/check.sh`. → `fix: create the admin on startup and build from a dockerfile [LV-11]`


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
