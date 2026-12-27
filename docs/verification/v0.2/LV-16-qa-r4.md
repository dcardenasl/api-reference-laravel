## Veredicto: PASS

**Tarea:** LV-16  
**Revisión:** r4  
**Baseline revisado:** `54f0c0e8cfdd572627dd947b0113d1fcd5ade37c..f606e7cfa3336f4ece8e11fbc54de59ce56edab5`  
**Alcance:** Revisión correctiva de la imagen de producción, el entrypoint, la documentación y las pruebas adjuntas. Se contrastó el hallazgo H1 de r3 y se conservaron los PASS previos de C1 y C3.

### Contexto recibido

- Plan y aceptación: LV-16, plan `api-reference-spec docs/plan/2026-12-27-v0.2-implementacion.md`; criterios C1–C3 según el paquete.
- Diff y baseline: diff entregado para `.dockerignore`, `Dockerfile.prod`, `README.md` y `scripts/`; SHA revisado `f606e7cfa3336f4ece8e11fbc54de59ce56edab5`.
- Contexto adicional del entorno QA: revisión previa r3, con C1 PASS, C2 FAIL (H1) y C3 PASS. La corrección añade comprobaciones de runtime para ambas variables TTL en `scripts/image-smoke.sh`; C1 y C3 conservan sus rutas y conducta.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Production image: FrankenPHP classic with opcache and cached config, no mounted code, worker from the same image. | `scripts/check-image.sh`, aserciones `need` para FrankenPHP, opcache, copia del código y entrypoint (`:16-32`); `scripts/image-smoke.sh` confirma que el rol worker queda activo desde la misma imagen (`:65-70`). Salidas adjuntas: `sh scripts/check-image.sh`, código 0, `check-image: ok`; `sh scripts/image-smoke.sh`, código 0, `worker running from the same image`. | PASS | no |
| C2 | It runs as a non-root user, listens on 8080, takes the variables of the spec and the README documents it. | `scripts/check-image.sh` comprueba `USER app`, UID fijo, puerto 8080 y documentación de variables (`:37-50`). `scripts/image-smoke.sh` verifica UID distinto de 0 (`:46-48`), login con `expires_in` 111 y configuración efectiva con TTL 111/222 (`:57-63`). Salidas adjuntas: `sh scripts/check-image.sh`, código 0, `check-image: ok`; `sh scripts/image-smoke.sh`, código 0, `runs as uid 10001`, `admin login 200` y `TTL variables applied (access 111, refresh 222)`. | PASS | no |
| C3 | From a clean tree it builds and, with PostgreSQL 19, health is 200 and the admin created at start logs in. | `scripts/image-smoke.sh` construye desde copia limpia (`:20-21`), arranca `postgres:19` (`:27-28`), espera health 200 (`:39-44`) y prueba el login del admin con respuesta 200 y token (`:50-55`). Salida adjunta: `sh scripts/image-smoke.sh`, código 0, `health 200`, `admin login 200` y `image-smoke: ok`. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh && sh scripts/check-image.sh && sh scripts/image-smoke.sh` | 0 | PASS; las tres suites de aceptación terminaron correctamente. |
| `sh scripts/check.sh` | 0 | PASS; perfil completo admitido antes de QA. |
| `sh scripts/check-image.sh` | 0 | `check-image: ok`. |
| `sh scripts/image-smoke.sh` | 0 | `health 200`; `runs as uid 10001`; `admin login 200`; TTL aplicados (access 111, refresh 222); worker activo; `image-smoke: ok`. |

### Hallazgos

- H1 (C2), bloqueante en r3: resuelto. `scripts/image-smoke.sh:57-63` comprueba los TTL efectivos en la respuesta de login y en `config:show reference`; la salida adjunta confirma ambos valores. Siguiente acción: ninguna.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos. Los códigos y resultados de suites registrados arriba son salidas adjuntas del runner.
- No quedan puntos de aceptación pendientes de verificación; no se propone un gate adicional.

C1: PASS  
C2: PASS  
C3: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"scripts/check-image.sh:16-32 comprueba FrankenPHP, opcache, código copiado y entrypoint; la salida adjunta de código 0 indica check-image: ok. scripts/image-smoke.sh:65-70 y su salida adjunta confirman el worker activo desde la misma imagen.","accion":"Ninguna."},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"scripts/check-image.sh:37-50 comprueba usuario no root, UID, puerto y documentación de variables. scripts/image-smoke.sh:46-48 y :57-63 comprueba UID no root y TTL efectivos; la salida adjunta de código 0 confirma uid 10001, login 200 y TTL 111/222.","accion":"Ninguna."},{"id":"C3","resultado":"PASS","responsable":"ninguno","evidencia":"scripts/image-smoke.sh:20-21, :27-28, :39-55 comprueba build desde copia limpia, PostgreSQL 19, health 200 y login del admin. La salida adjunta de código 0 confirma esos resultados.","accion":"Ninguna."}],"hallazgos":[{"id":"H1","criterio":"C2","bloqueante":true,"responsable":"constructor","detalle":"Resuelto en esta revisión: scripts/image-smoke.sh:57-63 comprueba los TTL efectivos en runtime y la salida adjunta confirma los valores 111 y 222.","estado":"resuelto"}]}
```
