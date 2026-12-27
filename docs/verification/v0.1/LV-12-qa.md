## Veredicto: FAIL

**Tarea:** LV-12  
**Revisión:** 1  
**Baseline revisado:** `d3c2b217078a89d844e7733f0afb48f3db5e9615..414d2125d6032efae44f2a053e81ce14c9ff4d81`  
**Alcance:** Correcciones de validación del nombre, bootstrap del administrador bajo concurrencia y prueba de carrera de refresh.

### Contexto recibido

- Plan y aceptación: [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md), criterios C1–C3 del paquete.
- Diff y baseline: diff recibido para LV-12; baseline asignado por el paquete y SHA revisado `414d2125d6032efae44f2a053e81ce14c9ff4d81`.
- Contexto adicional del entorno QA: paquete limpio; no se ejecutaron comandos en esta revisión.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | El límite de nombre (1 a 100) se valida después de recortar espacios en create, update y profile; 99 letras con dos espacios a cada lado se acepta y 101 produce `too_long`. | `tests/Unit/User/UserHttpTest.php`, `test_the_name_length_is_checked_after_trimming`: aserciones `assertCreated()` y `assertJsonPath('name', str_repeat('a', 99))` para create; `assertStatus(422)` y `assertJsonPath('errors.0.code', 'too_long')` para nombre de 101; `assertOk()` para update; `assertOk()` y `assertJsonPath('name', str_repeat('a', 99))`, más `assertStatus(422)` y `assertJsonPath('errors.0.code', 'too_long')` para profile. Salida adjunta: comando de UserHttpTest, código 0, 9 pruebas aprobadas. | PASS | no |
| C2 | Un segundo `auth:bootstrap-admin` concurrente que encuentra la violación única informa que ya existen usuarios y termina con código 0. | `tests/Unit/Auth/AdminBootstrapTest.php`, `test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0`: `assertSame(0, Artisan::call(...))`, `assertStringContainsString('Users already exist; nothing to do.', Artisan::output())`, `assertSame(1, DB::table('users')->count())`. La inserción previa usa el mismo correo y el índice único en memoria. Salida adjunta: comando de AdminBootstrapTest, código 0, 5 pruebas aprobadas. | PASS | no |
| C3 | Añadir `tests/Integration/RefreshRaceTest.php`: dos refresh concurrentes de un token dan exactamente un 200, forzados con un lock como en `CatalogRaceTest`. | `tests/Integration/RefreshRaceTest.php`, `test_concurrent_refreshes_of_one_token_give_exactly_one_200`: `waitForBlocked(2)` antes de liberar el lock y `assertSame([200, 401], $statuses)`, además de `assertSame(0, (int) $statement->fetchColumn())` para comprobar revocación. **La salida adjunta de AuthServiceTest no ejecuta ni demuestra esta prueba de integración.** No se adjuntó una salida del perfil completo que muestre la ejecución de `RefreshRaceTest`; el texto disponible solo registra código 0 para `sh scripts/check.sh`, sin resumen que permita verificar que incluyó esta prueba. | FAIL | sí |

### Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; el runner indica que fue cubierto por el perfil completo, sin resumen de pruebas adjunto. |
| `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php` | 0 | PASS; phpunit: 9 pruebas, 9 aprobadas, 110 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php` | 0 | PASS; phpunit: 5 pruebas, 5 aprobadas, 19 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AuthServiceTest.php` | 0 | PASS; phpunit: 10 pruebas, 10 aprobadas, 31 aserciones. |

### Hallazgos

- **Bloqueante, C3.** Evidencia: `tests/Integration/RefreshRaceTest.php:34` contiene la prueba de carrera, pero ninguna salida adjunta demuestra que se ejecutó; el comando específico de AuthServiceTest solo reporta 10 pruebas unitarias. Impacto: la aceptación exige la prueba de integración y su comportamiento concurrente, que no queda verificado por la salida recibida. **Siguiente acción: el Constructor debe aportar evidencia de ejecución de `RefreshRaceTest` mediante una salida adjunta que incluya esa prueba.** H1.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No se ejecutaron comandos en esta revisión. Las salidas de suites son las adjuntas por el runner.
- La ejecución de `tests/Integration/RefreshRaceTest.php` no está demostrada por las salidas adjuntas. Proponer el gate `V01-VERIFY` para verificar esa prueba antes del cierre de versión.

C1: PASS  
C2: PASS  
C3: FAIL

```json
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/User/UserHttpTest.php:73 — test_the_name_length_is_checked_after_trimming comprueba aceptación tras trim y rechazo too_long en create, update y profile; salida adjunta del comando: código 0, 9 pruebas aprobadas.","accion":"ninguna"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Auth/AdminBootstrapTest.php:62 — test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0 comprueba salida 0, mensaje y un único usuario; salida adjunta del comando: código 0, 5 pruebas aprobadas.","accion":"ninguna"},{"id":"C3","resultado":"FAIL","responsable":"constructor","evidencia":"tests/Integration/RefreshRaceTest.php:34 — la prueba comprueba [200, 401] tras waitForBlocked(2), pero las salidas adjuntas solo muestran AuthServiceTest (10 pruebas unitarias); no demuestran la ejecución de la prueba de integración.","accion":"Aportar salida adjunta de ejecución que incluya RefreshRaceTest."}],"hallazgos":[{"id":"H1","criterio":"C3","bloqueante":true,"responsable":"constructor","detalle":"La salida adjunta no demuestra que tests/Integration/RefreshRaceTest.php se ejecutó; adjuntar evidencia de su ejecución."}],"correcciones":[{"id":"H1","estado":"pendiente"}],"limites":["No se ejecutaron comandos en esta revisión.","No hay salida adjunta que demuestre la ejecución de tests/Integration/RefreshRaceTest.php."],"gates":["V01-VERIFY: verificar la ejecución de tests/Integration/RefreshRaceTest.php antes del cierre de versión."]}
```
