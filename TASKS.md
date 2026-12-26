# api-reference-laravel: Tareas

Contiene las colas activas y las colas preparadas para versiones planificadas. Lo completado vive en [ARCHIVES.md](ARCHIVES.md).
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md).

## Siguiente paso

v0.1 construida y verificada en `dev`; decidir su publicación.

## Cola activa

Aún no hay una versión en curso.

### v0.1: referencia Laravel

- [~] **LV-12: Correcciones de la QA de versión.** Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md). Depende de: LV-11. Archivos: `app/Features/User/`, `app/Features/Auth/`, `tests/`. Aceptación: (1) The user name length (1 to 100) is checked after trimming on create, update and profile: 99 letters behind 2 spaces is accepted, 101 letters is too_long. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`. (2) A second concurrent auth:bootstrap-admin that hits the unique violation reports that users already exist and exits 0. Pruebas: `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`. (3) Add tests/Integration/RefreshRaceTest.php: concurrent refreshes of one token give exactly one 200, forced with a lock as CatalogRaceTest does. Pruebas: `sh scripts/check.sh one tests/Unit/Auth/AuthServiceTest.php`. → `fix: trim user names before validating and make the admin bootstrap race safe [LV-12]`
- [~] **LV-12-S: Sucesora de LV-12.** Carril S. Aprobada por David; parte del último commit de LV-12 y completa lo que quedó pendiente. Archivos: `app/Features/Auth/`, `app/Features/User/`, `tests/`. Aceptación: (1) A name of 99 letters behind 2 spaces is accepted and 101 is too_long; a concurrent admin bootstrap exits 0 reporting existing users. The Director runs RefreshRaceTest. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`, `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`. → `fix: complete the remaining criterion of lv-12 [LV-12-S]`
- [ ] **LV-14: CI de publicación y enlaces públicos.** Carril S. Archivos: `.github/`, `README.md`. Aceptación: (1) quality.yml runs on pull requests to main and by hand; release.yml runs on v* tags and by hand with a tag input, and creates the GitHub Release from the CHANGELOG. Pruebas: `python3 .dcl/dcl.py workflow-check`, `grep -q 'tag:' .github/workflows/release.yml`. (2) quality.yml runs the full gate (verify), and README links point to https://github.com/dcardenasl/api-reference-spec with no relative or placeholder URL. Pruebas: `grep -q 'check.sh verify' .github/workflows/quality.yml`. → `ci: add quality and release workflows [LV-14]`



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
