## Veredicto: FAIL

**Tarea:** LV-12  
**Revisión:** 2  
**Baseline revisado:** `d3c2b217078a89d844e7733f0afb48f3db5e9615..0566dcf599cf4fd31036ef0ac70fe90e70a42ecc`  
**Alcance:** Correcciones de validación del nombre, bootstrap del administrador bajo concurrencia y prueba de carrera de refresh.

### Contexto recibido

- Plan y aceptación: LV-12, según el plan `docs/plan/2026-12-26-v0.1-implementacion.md`.
- Diff y baseline: diff de LV-12 contra el baseline asignado por el paquete; SHA revisado `0566dcf599cf4fd31036ef0ac70fe90e70a42ecc`.
- Contexto adicional del entorno QA: revisión correctiva 2; se contrastó el hallazgo H1 de la revisión anterior. No se ejecutaron comandos.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | The user name length (1 to 100) is checked after trimming on create, update and profile: 99 letters behind 2 spaces is accepted, 101 letters is too_long. | `tests/Unit/User/UserHttpTest.php`, `test_the_name_length_is_checked_after_trimming`: `assertCreated()` y `assertJsonPath('name', str_repeat('a', 99))` comprueban create; `assertStatus(422)` y `assertJsonPath('errors.0.code', 'too_long')` comprueban el límite superior; los PATCH comprueban update y profile. Salida adjunta de `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`: código 0, 9 pruebas aprobadas. | PASS | no |
| C2 | A second concurrent auth:bootstrap-admin that hits the unique violation reports that users already exist and exits 0. | `tests/Unit/Auth/AdminBootstrapTest.php`, `test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0`: `assertSame(0, Artisan::call(...))`, `assertStringContainsString(...)` y `assertSame(1, DB::table('users')->count())`. Salida adjunta de `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`: código 0, 5 pruebas aprobadas. | PASS | no |
| C3 | Add `tests/Integration/RefreshRaceTest.php`: concurrent refreshes of one token give exactly one 200, forced with a lock as CatalogRaceTest does. | `tests/Integration/RefreshRaceTest.php:34`: la prueba mantiene un lock y usa `waitForBlocked(2)` antes de liberar las solicitudes; `tests/Integration/RefreshRaceTest.php:49` comprueba los estados `[200, 401]`. Ninguna salida adjunta demuestra la ejecución de esta prueba de integración; la salida de AuthServiceTest solo informa 10 pruebas unitarias. | FAIL | sí |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; perfil completo cubierto por el runner. |
| `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php` | 0 | PASS; 9 pruebas, 9 aprobadas, 110 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php` | 0 | PASS; 5 pruebas, 5 aprobadas, 19 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AuthServiceTest.php` | 0 | PASS; 10 pruebas, 10 aprobadas, 31 aserciones. |

### Hallazgos

- **Bloqueante, C3.** Evidencia: `tests/Integration/RefreshRaceTest.php:34` contiene la prueba de concurrencia, pero las salidas adjuntas no muestran que se ejecutó. La salida de `AuthServiceTest` corresponde a pruebas unitarias y no demuestra la aceptación de la prueba de integración. Impacto: no queda verificado que las dos solicitudes concurrentes produzcan exactamente un 200. **Siguiente acción: el Constructor debe aportar una salida adjunta de ejecución que incluya `RefreshRaceTest`.** H1.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No se ejecutaron comandos en esta revisión; las suites y salidas registradas son las adjuntas por el runner.
- La ejecución de `tests/Integration/RefreshRaceTest.php` no está demostrada. Proponer el gate `V01-VERIFY` para verificarla antes del cierre de versión.

C1: PASS  
C2: PASS  
C3: FAIL

```json
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/User/UserHttpTest.php, test_the_name_length_is_checked_after_trimming: assertCreated/assertJsonPath confirman aceptación tras trim en create; assertStatus(422)/assertJsonPath('errors.0.code', 'too_long') comprueban rechazo en create, update y profile. Salida adjunta del comando específico: código 0, 9 pruebas aprobadas.","accion":"ninguna"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Auth/AdminBootstrapTest.php, test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0: assertSame(0, Artisan::call(...)), assertStringContainsString(...) y assertSame(1, DB::table('users')->count()). Salida adjunta del comando específico: código 0, 5 pruebas aprobadas.","accion":"ninguna"},{"id":"C3","resultado":"FAIL","responsable":"constructor","evidencia":"tests/Integration/RefreshRaceTest.php:34 y :49: la prueba usa el lock, espera dos solicitudes bloqueadas y afirma [200, 401], pero ninguna salida adjunta demuestra su ejecución; AuthServiceTest solo informa pruebas unitarias.","accion":"Aportar una salida adjunta de ejecución que incluya tests/Integration/RefreshRaceTest.php."}],"hallazgos":[{"id":"H1","criterio":"C3","bloqueante":true,"responsable":"constructor","detalle":"La salida adjunta no demuestra la ejecución de tests/Integration/RefreshRaceTest.php; adjuntar evidencia de esa ejecución."}],"correcciones":[{"id":"H1","estado":"pendiente"}],"limites":["No se ejecutaron comandos en esta revisión; las salidas provienen del runner.","No hay salida adjunta que demuestre la ejecución de tests/Integration/RefreshRaceTest.php."],"gates":["V01-VERIFY: verificar la ejecución de tests/Integration/RefreshRaceTest.php antes del cierre de versión."]}
```
