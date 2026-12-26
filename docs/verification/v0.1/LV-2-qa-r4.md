# Informe de QA de tarea

## Veredicto: PASS

**Tarea:** LV-2  
**Revisión:** r4  
**Baseline revisado:** `18c4aa571821fc4109ca8c8936ff412fa8553890..7237e7a691cea3726bd5d996cdb06ebb9fc357fe`  
**Alcance:** Errores Problem Details, validación estricta de solicitudes y consultas de listados.

### Contexto recibido

- Plan y aceptación: LV-2, errores, validación y listados; criterios C1–C3 del paquete.
- Diff y baseline: diff recibido en el paquete; commit revisado `7237e7a691cea3726bd5d996cdb06ebb9fc357fe`, con baseline inicial `18c4aa571821fc4109ca8c8936ff412fa8553890`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Every error is application/problem+json as A.2 (401, 403, 404, 405, 409, 422, 500 without internals). | `tests/Unit/ProblemDetailsTest.php`, `test_401_carries_www_authenticate_bearer` (asserts de tipo, estado y header); pruebas de 403, 404, 405, 409, 422 y `test_500_leaks_no_sql_path_or_trace_even_in_debug` (asserts de contenido y ausencia de internals). El diff centraliza el mapeo en `app/Common/ProblemDetails.php`. El runner adjunta la suite con código 0: 9/9 pruebas, 96 asserts. | PASS | no |
| C2 | A base form request rejects unknown fields, wrong JSON types and invalid JSON, keeps blanks untrimmed, supports PATCH, and answers invalid_format to U+0000 in body or q. | `tests/Unit/StrictRequestTest.php`: `test_an_unknown_field_is_422_unknown_field`, `test_wrong_json_types_are_rejected_without_coercion`, `test_blank_strings_are_kept_untrimmed_and_not_nulled`, `test_invalid_json_is_400`, pruebas PATCH y `test_u0000_in_the_body_is_invalid_format`; sus asserts comprueban los códigos, estados y valores conservados. Para U+0000 en `q`, `tests/Unit/ListQueryTest.php`, `test_q_empty_is_ignored_and_u0000_is_invalid_format`, assert de `q => invalid_format`; implementación en `app/Common/ListQuery.php`. El runner adjunta la suite estricta con código 0: 15/15 pruebas, 66 asserts. | PASS | no |
| C3 | A list query helper implements pagination, sort and search of A.3, with links and meta. | `tests/Unit/ListQueryTest.php`: `test_it_builds_the_search_order_and_window` comprueba SQL y bindings; pruebas de paginación y límites comprueban offset, orden y límites; `test_envelope_for_the_first_middle_and_last_pages`, `test_envelope_with_no_results_and_past_the_last_page` y `test_links_keep_filters_sort_and_search_encoded` comprueban meta y links. El runner adjunta la suite con código 0: 13/13 pruebas, 59 asserts. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; cubierto por el perfil completo, admitido antes de QA. |
| `sh scripts/check.sh one tests/Unit/ProblemDetailsTest.php` | 0 | PASS; phpunit, 9/9 pruebas, 96 asserts. |
| `sh scripts/check.sh one tests/Unit/StrictRequestTest.php` | 0 | PASS; phpunit, 15/15 pruebas, 66 asserts. |
| `sh scripts/check.sh one tests/Unit/ListQueryTest.php` | 0 | PASS; phpunit, 13/13 pruebas, 59 asserts. |

### Hallazgos

- Ninguno.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; la revisión se basa en el diff y las salidas adjuntas por el runner.
- No quedan puntos de aceptación sin verificar ni gates `Vxx-VERIFY` pendientes.

C1: PASS  
C2: PASS  
C3: PASS

```json
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/ProblemDetailsTest.php: asserts de estado, tipo, headers y ausencia de internals; salida adjunta: código 0, 9/9 pruebas, 96 asserts.","accion":"ninguno"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/StrictRequestTest.php: asserts de campos desconocidos, tipos, JSON inválido, blanks, PATCH y U+0000 en body; tests/Unit/ListQueryTest.php: assert de q => invalid_format para U+0000. Salidas adjuntas: código 0 en ambas suites.","accion":"ninguno"},{"id":"C3","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/ListQueryTest.php: asserts de SQL, bindings, límites, orden, links y meta; salida adjunta: código 0, 13/13 pruebas, 59 asserts.","accion":"ninguno"}],"hallazgos":[]}
```
