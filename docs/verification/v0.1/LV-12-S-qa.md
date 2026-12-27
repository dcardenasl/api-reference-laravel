# Informe de QA de tarea

## Veredicto: FAIL

**Tarea:** LV-12-S  
**Revisión:** 1  
**Baseline revisado:** `e825d4e37e434f7c8e84ab2a970c889d2e2dcebd..75ab676fef2b3cc21b3736b04c2b53dce15a4f82`  
**Alcance:** Validación del largo del nombre, bootstrap concurrente del administrador y prueba de carrera de refresh incluida en el diff.

### Contexto recibido

- Plan y aceptación: nombre de 99 letras con dos espacios debe aceptarse; nombre de 101 letras debe devolver `too_long`; bootstrap concurrente debe salir con código 0 e informar que ya existen usuarios; el Director ejecuta `RefreshRaceTest`.
- Diff y baseline: diff recibido para `LV-12-S`; baseline automático `e825d4e37e434f7c8e84ab2a970c889d2e2dcebd`, SHA revisado `75ab676fef2b3cc21b3736b04c2b53dce15a4f82`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | A name of 99 letters behind 2 spaces is accepted and 101 is too_long; a concurrent admin bootstrap exits 0 reporting existing users. The Director runs RefreshRaceTest. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`, `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`. | `tests/Unit/User/UserHttpTest.php`, `test_the_name_length_is_checked_after_trimming`: comprueba creación con nombre acolchado mediante `assertCreated()` y el nombre recortado mediante `assertJsonPath('name', str_repeat('a', 99))`; también comprueba 101 letras con `assertStatus(422)` y `assertJsonPath('errors.0.code', 'too_long')`. La misma prueba comprueba actualizaciones de usuario y perfil. `tests/Unit/Auth/AdminBootstrapTest.php`, `test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0`: comprueba `assertSame(0, Artisan::call(...))`, el mensaje con `assertStringContainsString(...)` y que siga habiendo un usuario. El diff agrega `tests/Integration/RefreshRaceTest.php`, pero las salidas adjuntas no muestran su ejecución. | FAIL | sí |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; el runner indica que quedó cubierto por el perfil completo. |
| `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php` | 0 | PASS; PHPUnit: 9 pruebas, 9 aprobadas, 110 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php` | 0 | PASS; PHPUnit: 5 pruebas, 5 aprobadas, 19 aserciones. |

### Hallazgos

- **Bloqueante, C1.** `tests/Integration/RefreshRaceTest.php:16` define la prueba de carrera, pero ninguna salida adjunta acredita que `RefreshRaceTest` se haya ejecutado; el único perfil adjunto es `sh scripts/check.sh`, sin un resumen que identifique esa prueba. La aceptación pide que el Director la ejecute. **Impacto:** no queda demostrada la prueba de carrera exigida. **Siguiente acción: el Constructor debe aportar una ejecución reproducible de `RefreshRaceTest` en las salidas de aceptación.**

## Observaciones no bloqueantes

- El caso de nombre con espacios se prueba en creación, actualización de usuario y actualización del perfil; el caso de 101 letras se prueba también en esos flujos.

## Límites y gates pendientes

- No ejecuté comandos, pruebas ni `git`; registré únicamente las salidas adjuntas por el runner.
- Gate propuesto: `Vxx-VERIFY` para verificar la ejecución de `RefreshRaceTest`.

C1: FAIL

```json
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"FAIL","responsable":"constructor","evidencia":"tests/Integration/RefreshRaceTest.php:16: la prueba está definida, pero ninguna salida adjunta acredita su ejecución; las salidas listan el perfil completo y las suites unitarias indicadas.","accion":"Aportar una ejecución reproducible de RefreshRaceTest en las salidas de aceptación."}],"hallazgos":[{"id":"H1","criterio":"C1","bloqueante":true,"responsable":"constructor","detalle":"La aceptación exige ejecutar RefreshRaceTest, pero las salidas adjuntas no muestran esa ejecución. Siguiente acción: el Constructor debe aportar una ejecución reproducible de RefreshRaceTest."}]}
```
