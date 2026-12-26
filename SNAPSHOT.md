# api-reference-laravel: Snapshot

> Actualizado: 2026-12-26 · Lo escribe `cerrar-sesion`; lo lee `abrir-sesion` y `./dcl hoy`.
> Mantenerlo corto: esto no es un registro, es la forma de retomar en frío.

## Dónde quedé

v0.1 construida e integrada en `dev`, con QA de versión en PASS. Sin publicar y sin remoto. Detalle en
[la verificación](docs/verification/v0.1.md).

«Siguiente paso» de `TASKS.md` está desactualizado; el estado vigente es el de este archivo.

## Próximo paso

Decidir la publicación (`ARCHIVES.md` y el roadmap se actualizan ahí).

## Bloqueos

- (ninguno)

## Decisiones pendientes de David

- Publicación: crear el repositorio y hacer push no está autorizado.
- Ventana de 900 s con permisos tras desactivar un administrador.
- Recorte del nombre en categorías y productos.

## Verificado y no verificado

- Verificado: 192 unitarias, 12 de integración y conformidad 5 de 5 en clon limpio, en contenedores y en el equipo.
- No verificado: reinicio con proceso real dentro de la suite y tiempo de exportación con aserción.

## Comandos para retomar

```bash
git branch --show-current
git status --short
python3 .dcl/dcl.py doc-check
```
