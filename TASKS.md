# api-reference-laravel: Tareas

Contiene las colas activas y las colas preparadas para versiones planificadas. Lo completado vive en [ARCHIVES.md](ARCHIVES.md).
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md).

## Siguiente paso

v0.1.0 cerrada en `dev` (CHANGELOG, ROADMAP, ARCHIVES y [verificación](docs/verification/v0.1.md)). Pendiente, cada paso
con aprobación de David: commit `chore: release v0.1.0` como último de `dev`, PR de `dev` a `main`, merge, tag `v0.1.0`
sobre `main` y comprobación de `release.yml`. Después, David decide la próxima entrega.

## Cola activa

Vacía. La cola de v0.1 está archivada en [ARCHIVES.md](ARCHIVES.md). Las filas `LV-12` y `LV-12-S` quedaron `[~]` con
cierre con límite; su trabajo lo completó `LV-12-S-S`. La frase sobre la ejecución de `RefreshRaceTest` por el Director quedó sin evidencia (cierre con límite).

### v0.2: contrato e imagen de producción

- [ ] **LV-15: Reglas nuevas del contrato.** Carril S. Plan: api-reference-spec docs/plan/2026-12-27-v0.2-implementacion.md. Requiere ARS-19 integrada en la spec. Archivos: `app/`, `tests/`, `CHANGELOG.md`. Aceptación: (1) q longer than 200 code points is 422 too_long on every list, and 200 is accepted. Pruebas: `sh scripts/check.sh one tests/Unit/Common/ContractRulesTest.php`. → `fix: follow the v0.2 contract rules [LV-15]`
- [ ] **LV-16: Imagen de producción.** Carril M. Depende de: LV-15. Plan: api-reference-spec docs/plan/2026-12-27-v0.2-implementacion.md. Archivos: `Dockerfile.prod`, `.dockerignore`, `scripts/`, `README.md`. Aceptación: (1) Production image: FrankenPHP classic with opcache and cached config, no mounted code, worker from the same image. Pruebas: `sh scripts/check-image.sh`. (2) It runs as a non-root user, listens on 8080, takes the variables of the spec and the README documents it. Pruebas: `sh scripts/check-image.sh`. (3) From a clean tree it builds and, with PostgreSQL 19, health is 200 and the admin created at start logs in. Pruebas: `sh scripts/image-smoke.sh`. → `build: add the production image [LV-16]`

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
