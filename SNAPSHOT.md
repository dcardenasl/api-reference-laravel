# api-reference-laravel: Snapshot

> Actualizado: 2026-12-26 · Lo escribe `cerrar-sesion`; lo lee `abrir-sesion` y `./dcl hoy`.
> Mantenerlo corto: esto no es un registro, es la forma de retomar en frío.

## Dónde quedé

v0.1.0 cerrada documentalmente en `dev` (CHANGELOG, ROADMAP, ARCHIVES y `docs/verification/v0.1.md`), sin gates abiertos.
David aprobó la publicación como repositorio público de `dcardenasl`. Aún no hay commit de release, PR, merge ni tag.

## Próximo paso

Con aprobación de David, cada paso por separado: commit `chore: release v0.1.0` como último de `dev` (skill
`commit-flow`), PR de `dev` a `main` (skill `release`), merge, tag `v0.1.0` sobre `main` y comprobación de `release.yml`.

## Bloqueos

- (ninguno)

## Decisiones pendientes de David

- Aprobar, por separado, el commit de release, el merge a `main` y el tag `v0.1.0`.
- Próxima entrega del roadmap: por decidir. Ninguna versión planificada en este repo.
- Ventana de 900 s con permisos tras desactivar un administrador: el contrato lo admite, pero conviene que David lo confirme.
- Cierre con límite de LV-12 y LV-12-S (la frase de `RefreshRaceTest`): aceptarlo como está o abrir un gate.

## Verificado y no verificado

- Verificado hoy (2026-12-26): `sh scripts/check.sh verify` con rc 0 (194 pruebas unitarias, Larastan, deptrac, Pint y 12
  pruebas de integración contra PostgreSQL 19); conformidad 5 de 5 contra `api-reference-spec` en `a68023e` (sin cambios de
  `openapi/` ni `conformance/` desde entonces), con PostgreSQL 19 de `compose.yaml` y `scripts/conformance.sh`.
- No verificado: reinicio con proceso real dentro de la suite y tiempo de exportación con aserción. Los workflows de
  GitHub Actions (`quality.yml`, `release.yml`) no se han ejecutado: se verán en el PR a `main` y en el tag.

## Comandos para retomar

```bash
git branch --show-current
git status --short
python3 .dcl/dcl.py doc-check
```
