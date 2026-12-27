## Veredicto: FAIL

**Tarea:** LV-12-S  
**Revisión:** 2  
**Baseline revisado:** `e825d4e37e434f7c8e84ab2a970c889d2e2dcebd..c7ce376b91095518027a2d2bc1133d9bb468f49e`  
**Alcance:** Validación del largo del nombre, bootstrap concurrente del administrador y ejecución de `RefreshRaceTest`.

### Contexto recibido

- Plan y aceptación: se acepta un nombre de 99 letras rodeado por dos espacios y se rechaza uno de 101 letras con `too_long`; un bootstrap concurrente termina con código 0 e informa que ya existen usuarios; el Director ejecuta `RefreshRaceTest`.
- Diff y baseline: diff de la tarea LV-12-S sobre el baseline indicado; SHA revisado `c7ce376b91095518027a2d2bc1133d9bb468f49e`.
- Contexto adicional del entorno QA: revisión correctiva 2; la revisión anterior dejó pendiente la evidencia de ejecución de `RefreshRaceTest`.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | A name of 99 letters behind 2 spaces is accepted and 101 is too_long; a concurrent admin bootstrap exits 0 reporting existing users. The Director runs RefreshRaceTest. Pruebas: `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`, `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php`. | `tests/Unit/User/UserHttpTest.php`, `test_the_name_length_is_checked_after_trimming`: `assertCreated()` y `assertJsonPath('name', str_repeat('a', 99))` para el nombre padded; `assertStatus(422)` y `assertJsonPath('errors.0.code', 'too_long')` para 101 letras. `tests/Unit/Auth/AdminBootstrapTest.php`, `test_a_concurrent_bootstrap_that_hits_the_unique_violation_reports_existing_users_and_exits_0`: `assertSame(0, Artisan::call(...))` y `assertStringContainsString('Users already exist; nothing to do.', Artisan::output())`. La prueba `tests/Integration/RefreshRaceTest.php:16` está definida, pero ninguna salida adjunta acredita que se ejecutó. | FAIL | sí |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; el runner indica que quedó cubierto por el perfil completo, sin resumen que identifique `RefreshRaceTest`. |
| `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php` | 0 | PASS; PHPUnit: 9 pruebas, 9 aprobadas, 110 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php` | 0 | PASS; PHPUnit: 5 pruebas, 5 aprobadas, 19 aserciones. |

### Hallazgos

- **Bloqueante, C1.** `tests/Integration/RefreshRaceTest.php:16` define la prueba de carrera, pero las salidas adjuntas no acreditan su ejecución. El perfil completo adjunto solo muestra código de salida 0, sin un resumen que identifique esa prueba. **Impacto:** falta demostrar una parte explícita de la aceptación. **Siguiente acción: el Constructor debe aportar una ejecución reproducible de `RefreshRaceTest` en las salidas de aceptación.**

## Observaciones no bloqueantes

Ninguna.

## Límites y gates pendientes

- No ejecuté comandos, pruebas ni `git`; registré únicamente las salidas adjuntas por el runner.
- No queda acreditada la ejecución de `RefreshRaceTest`. Gate propuesto: `Vxx-VERIFY` para verificar y adjuntar su ejecución.

C1: FAIL

```json
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"FAIL","responsable":"constructor","evidencia":"tests/Integration/RefreshRaceTest.php:16: la prueba está definida, pero ninguna salida adjunta acredita su ejecución; las salidas registran el perfil completo y las dos suites unitarias indicadas.","accion":"Aportar una ejecución reproducible de RefreshRaceTest en las salidas de aceptación."}],"hallazgos":[{"id":"H1","criterio":"C1","bloqueante":true,"responsable":"constructor","detalle":"La aceptación exige ejecutar RefreshRaceTest, pero las salidas adjuntas no muestran esa ejecución. Impacto: falta demostrar la prueba de carrera. Siguiente acción: el Constructor debe aportar una ejecución reproducible de RefreshRaceTest."}]}
```
