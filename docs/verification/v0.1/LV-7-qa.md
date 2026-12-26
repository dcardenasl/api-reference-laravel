## Veredicto: PASS

**Tarea:** LV-7  
**Revisión:** 1  
**Baseline revisado:** `4c132e5647bc893a15b65ee5f57fd0fad1ff9db3..c4394141a12a5803d76bdca35a52ef069fd25b58`  
**Alcance:** Exportación de productos: HTTP, acceso a trabajos, procesamiento en cola y formato CSV.

### Contexto recibido

- Plan y aceptación: LV-7, exportación y worker; criterios C1–C3.
- Diff y baseline: diff recibido en el paquete; baseline inicial `4c132e5647bc893a15b65ee5f57fd0fad1ff9db3`, SHA revisado `c4394141a12a5803d76bdca35a52ef069fd25b58`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | POST responde 202 con Location; solo el propietario o un admin puede ver el trabajo; el resultado responde 409 hasta que tenga éxito. | `tests/Unit/Export/ExportHttpTest.php`, `test_an_export_answers_202_with_the_pending_job_and_location_and_queues_it`: `assertStatus(202)` y `assertHeader('Location', ...)`; `test_the_owner_reads_the_job_and_another_user_gets_404`: `assertOk()` para propietario y `assertStatus(404)` para otro usuario; `test_an_admin_reads_any_job`: `assertOk()` para admin; `test_the_result_is_409_until_the_job_succeeded`: `assertStatus(409)` para pending, running y failed. Runner: código 0, PASS; 9 pruebas, 54 aserciones. | PASS | no |
| C2 | Job Laravel despachado después del commit; paginación por `(created_at, id)` sin offset; trabajos running obsoletos fallan; prueba de integración con 1000 productos y reinicio del worker. | `tests/Unit/Export/ExportJobTest.php`, `test_the_job_is_queued_only_after_the_commit`: comprueba cola y rollback; `test_rows_are_ordered_by_created_at_then_id_across_pages`: verifica orden y paginación; `test_pages_seek_with_a_cursor_not_an_offset`: `assertStringNotContainsString('offset', ...)` y `assertStringContainsString(... '("created_at", "id") > (?, ?)' ...)`; `test_a_stale_running_job_is_failed_and_not_run`: comprueba estado failed. `tests/Integration/ExportTest.php`, `test_a_worker_exports_1000_products_in_order` y `test_a_restarted_worker_finishes_the_export_the_dead_one_held`: comprueban 1000 productos, worker y reinicio. Runner: código 0, PASS para `ExportJobTest.php`; salida adjunta con traza parcial, sin resumen de conteo. | PASS | no |
| C3 | CSV sigue RFC 4180 y A.6; antepone una comilla simple a texto que empieza con `=`, `+`, `-`, `@`, tab o CR. | `tests/Unit/Export/CsvTest.php`, `test_fields_with_a_comma_a_quote_or_a_line_break_are_quoted_and_quotes_doubled`: aserciones de comas, comillas y saltos; `test_a_text_value_that_starts_like_a_formula_gets_a_single_quote`: proveedor de casos para los seis prefijos; `test_the_guard_runs_before_the_quoting`: aserción de guardia antes de quoting. Runner: código 0, PASS; 13 pruebas, 18 aserciones. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh && sh scripts/check.sh one tests/Unit/Export/ExportHttpTest.php && sh scripts/check.sh one tests/Unit/Export/ExportJobTest.php && sh scripts/check.sh one tests/Unit/Export/CsvTest.php` | No indicado para este comando combinado | La salida adjunta identifica los comandos individuales; el perfil completo figura cubierto antes de QA. |
| `sh scripts/check.sh` | 0 | PASS; perfil completo cubierto antes de QA. |
| `sh scripts/check.sh one tests/Unit/Export/ExportHttpTest.php` | 0 | PASS; 9 pruebas, 54 aserciones. |
| `sh scripts/check.sh one tests/Unit/Export/ExportJobTest.php` | 0 | PASS; la salida adjunta contiene una traza parcial, sin resumen de conteo. |
| `sh scripts/check.sh one tests/Unit/Export/CsvTest.php` | 0 | PASS; 13 pruebas, 18 aserciones. |

### Hallazgos

Ninguno.

## Observaciones no bloqueantes

Ninguna.

## Límites y gates pendientes

No se ejecutaron comandos en esta revisión. Se usaron el diff y las salidas adjuntas por el runner; no se verificó el checkout ni se atribuyeron las salidas a otro commit. No quedan puntos de aceptación sin verificar; no se propone gate `Vxx-VERIFY`.

C1: PASS  
C2: PASS  
C3: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Export/ExportHttpTest.php: aserciones de 202/Location, visibilidad de propietario/admin y 409 hasta succeeded; runner reportó código 0, PASS.","accion":"ninguna"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Export/ExportJobTest.php: aserciones de after-commit, cursor (created_at, id), ausencia de offset y fallo de stale; tests/Integration/ExportTest.php: casos de 1000 productos y reinicio del worker. Runner reportó código 0, PASS para ExportJobTest.php.","accion":"ninguna"},{"id":"C3","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Export/CsvTest.php: aserciones de RFC 4180 y casos de prefijos de fórmula; runner reportó código 0, PASS.","accion":"ninguna"}],"hallazgos":[]}
```
