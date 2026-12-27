# api-reference-laravel: Archivo de entregas

Registro de lo completado, con su evidencia. Se escribe una vez por versión publicada.
Reglas en el [protocolo de trabajo](docs/protocols/protocolo-trabajo.md#2-archivesmd-lo-completado-con-su-evidencia).

## Índice

- [v0.2: contrato e imagen de producción (LV-15 y LV-16; publicada como v0.2.0)](#v02-contrato-e-imagen-de-producción-lv-15-y-lv-16-publicada-como-v020)
- [v0.1: referencia Laravel (LV-1 a LV-14; publicada como v0.1.0)](#v01-referencia-laravel-lv-1-a-lv-14-publicada-como-v010)

### v0.2: contrato e imagen de producción (LV-15 y LV-16; publicada como v0.2.0)

Plan: `api-reference-spec`, `docs/plan/2026-12-27-v0.2-implementacion.md` · Verificación: [v0.2](docs/verification/v0.2.md) · Tareas integradas: [docs/tareas/v0.2.md](docs/tareas/v0.2.md)

Gates abiertos: ninguno.

- [x] **LV-15: Reglas nuevas del contrato.** → `fix: follow the v0.2 contract rules [LV-15]`
- [x] **LV-16: Imagen de producción.** → `build: add the production image [LV-16]`

### v0.1: referencia Laravel (LV-1 a LV-14; publicada como v0.1.0)

Plan: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md) · ADR: `docs/adr/` · Verificación: [v0.1](docs/verification/v0.1.md) · Tareas integradas: [docs/tareas/v0.1.md](docs/tareas/v0.1.md) · Release: pendiente (tag `v0.1.0` sobre `main`, tras el merge del PR de `dev`).

Gates abiertos: ninguno.

Cierres con límite de la cola de v0.1 (detalle en [docs/tareas/cierres-con-limite.md](docs/tareas/cierres-con-limite.md)). Su trabajo lo completaron las sucesoras que siguen:

- [~] **LV-12: Correcciones de la QA de versión.** Cierre con límite: el único FAIL pedía la salida de una prueba de integración que el runner no puede ejecutar; el Director la ejecutó en la rama y detectó la mutación. Sucesora: LV-12-S-S (nombres de usuario recortados y arranque del admin sin carrera). → `fix: trim user names before validating and make the admin bootstrap race safe [LV-12]`
- [~] **LV-12-S: Sucesora de LV-12.** Cierre con límite: la frase sobre la ejecución de `RefreshRaceTest` por el Director pedía evidencia que el runner no puede producir. Sucesora: LV-12-S-S. → `fix: complete the remaining criterion of lv-12 [LV-12-S]`

Tareas integradas, con su commit de cierre:

- [x] **LV-1: Esquema, configuración y salud.** Ver `docs/tareas/v0.1.md`.
- [x] **LV-2: Errores, validación y listados.**
- [x] **LV-3: Autenticación y admin inicial.**
- [x] **LV-4: Auditoría.**
- [x] **LV-5: Usuarios, perfil y último admin.**
- [x] **LV-6: Categorías y productos.**
- [x] **LV-7: Exportación y worker.**
- [x] **LV-8: Conformidad y entorno local.**
- [x] **LV-9: Documentos públicos.**
- [x] **LV-10: Precisión de occurred_at.**
- [x] **LV-11: Arranque desde un clon limpio.** El primer clon limpio falló (el admin inicial no se creaba, `compose.yaml` usaba `dockerfile_inline`); corregido en `0bde6fe`.
- [x] **LV-12-S-S: Sucesora de LV-12-S.** Commit: `fix: complete the remaining criterion of lv-12-s [LV-12-S-S]` (`5534143`).
- [x] **LV-13: Recorte de nombres en categorías y productos.** Commit: `fix: trim category and product names [LV-13]` (`08d9853`).
- [x] **LV-14: CI de publicación y enlaces públicos.** Commit: `ci: add quality and release workflows [LV-14]` (`918d41b`).

Hallazgo de la QA de versión, cerrado por LV-13: categorías y productos medían el nombre sin recortar. LV-13 los alinea con la regla de la spec (ARS-17), igual que las otras referencias.
