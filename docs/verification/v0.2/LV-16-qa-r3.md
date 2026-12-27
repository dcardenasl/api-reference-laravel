## Veredicto: FAIL

**Tarea:** LV-16  
**Revisión:** r3  
**Baseline revisado:** `54f0c0e8cfdd572627dd947b0113d1fcd5ade37c..cfd32c066f8c6e4c112d1d4283c817c38b2186ee`  
**Alcance:** Revisión del diff de la imagen de producción, su entrypoint, documentación y pruebas de aceptación adjuntas.

### Contexto recibido

- Plan y aceptación: LV-16, imagen de producción; criterios C1–C3.
- Diff y baseline: paquete recibido, desde `54f0c0e8cfdd572627dd947b0113d1fcd5ade37c` hasta `cfd32c066f8c6e4c112d1d4283c817c38b2186ee`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Production image: FrankenPHP classic with opcache and cached config, no mounted code, worker from the same image. | `sh scripts/check-image.sh` — código 0, salida `check-image: ok`. El script comprueba FrankenPHP, opcache, ausencia de `VOLUME`, cachés en el entrypoint y el rol `worker`; `scripts/image-smoke.sh` — código 0, salida `worker running from the same image`. Defecto visible: `Dockerfile.prod:21` instala el runtime FrankenPHP sin declarar `SERVER_NAME` como entorno heredable al entrypoint, pero no se identifica aquí un incumplimiento adicional de C1. | PASS | no |
| C2 | It runs as a non-root user, listens on 8080, takes the variables of the spec and the README documents it. | `sh scripts/check-image.sh` — código 0, salida `check-image: ok`; el script busca `USER app`, `EXPOSE 8080` y las seis variables en README. `sh scripts/image-smoke.sh` — código 0, salida `runs as uid 10001`. Defecto: `scripts/check-image.sh:45-47` solo verifica que los nombres de variables aparezcan en README; no verifica que el contenedor acepte `ACCESS_TOKEN_TTL_SECONDS` ni `REFRESH_TOKEN_TTL_SECONDS`. El código de la imagen copia el proyecto y usa configuración Laravel, pero la prueba no comprueba esas variables en ejecución ni la configuración correspondiente. | FAIL | sí |
| C3 | From a clean tree it builds and, with PostgreSQL 19, health is 200 and the admin created at start logs in. | `sh scripts/image-smoke.sh` — código 0; salidas `health 200`, `runs as uid 10001`, `admin login 200` y `worker running from the same image`. El script crea una copia limpia, construye la imagen, inicia `postgres:19`, espera health y comprueba el login del admin. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh && sh scripts/check-image.sh && sh scripts/image-smoke.sh` | 0 | El runner informó las tres suites en verde; salidas individuales abajo. |
| `sh scripts/check.sh` | 0 | Cubierto por el perfil completo, admitido antes de QA. |
| `sh scripts/check-image.sh` | 0 | `check-image: ok` |
| `sh scripts/image-smoke.sh` | 0 | `health 200`; `runs as uid 10001`; `admin login 200`; `worker running from the same image`; `image-smoke: ok` |
| `sh scripts/check.sh` (perfil completo) | 0 | PASS, según la salida adjunta del runner. |

### Hallazgos

- **Bloqueante, C2.** Evidencia: `scripts/check-image.sh:45-47`. La prueba verifica únicamente que los nombres de las variables estén escritos en README, así que no demuestra que las variables de TTL de la especificación sean aceptadas por la imagen. Impacto: C2 no queda comprobado en su requisito de variables. **Siguiente acción: el Constructor** debe añadir una comprobación que demuestre que ambas variables de TTL llegan a la configuración efectiva de la aplicación, y documentar o corregir el cableado si corresponde.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; las suites y códigos de salida consignados son los resultados adjuntos por el runner.
- Gate propuesto: `V02-VERIFY` para verificar que `ACCESS_TOKEN_TTL_SECONDS` y `REFRESH_TOKEN_TTL_SECONDS` se aplican en runtime. El Mantenedor debe incorporarlo a `TASKS.md` antes del cierre de versión.

C1: PASS  
C2: FAIL  
C3: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"scripts/check-image.sh (salida adjunta: código 0, check-image: ok) y scripts/image-smoke.sh (salida adjunta: código 0, worker running from the same image).","accion":"Ninguna."},{"id":"C2","resultado":"FAIL","responsable":"constructor","evidencia":"scripts/check-image.sh:45-47 comprueba la presencia textual de los nombres de variables en README, pero no demuestra que ACCESS_TOKEN_TTL_SECONDS y REFRESH_TOKEN_TTL_SECONDS se acepten y apliquen en runtime.","accion":"Añadir una comprobación de runtime para ambas variables y corregir el cableado de configuración si no se aplican."},{"id":"C3","resultado":"PASS","responsable":"ninguno","evidencia":"scripts/image-smoke.sh (salida adjunta: código 0, health 200 y admin login 200 con PostgreSQL 19).","accion":"Ninguna."}],"hallazgos":[{"id":"H1","criterio":"C2","bloqueante":true,"responsable":"constructor","detalle":"scripts/check-image.sh:45-47 solo comprueba que los nombres de variables aparezcan en README; no demuestra que las variables TTL de la especificación sean aceptadas y se apliquen en runtime. Añadir esa comprobación y corregir el cableado de configuración si hace falta."}]}
```
