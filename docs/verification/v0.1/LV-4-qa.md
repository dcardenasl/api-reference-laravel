# Informe de QA de tarea

## Veredicto: FAIL

**Tarea:** LV-4  
**Revisión:** 1  
**Baseline revisado:** `ab390f1b61de1a0ece9cc0d795466003948bf4e4..5c44ebdd3befb60db59b76212e6fa9db6c1700e0`  
**Alcance:** servicio de auditoría y sus dos operaciones de lectura, según la aceptación de LV-4.

### Contexto recibido

- Plan y aceptación: LV-4, según el plan v0.1; el criterio C2 referencia A.6.
- Diff y baseline: diff entregado por el runner, desde `ab390f1b61de1a0ece9cc0d795466003948bf4e4` hasta el SHA revisado `5c44ebdd3befb60db59b76212e6fa9db6c1700e0`.
- Contexto adicional del entorno QA: solo el paquete recibido. No se consultaron documentos ajenos a la tarea.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | El servicio registra create, update y delete en la transacción del llamador, con actor y cambios, sin contraseña, y expone métodos para otras features. | `tests/Unit/Audit/AuditServiceTest.php`, `test_create_records_the_actor_and_the_new_fields`: aserciones de actor, acción, tipo, entidad y cambios (líneas 39–46). `test_update_keeps_only_the_changed_fields_with_the_same_keys`: aserciones de actor, acción y campos modificados (líneas 53–59). `test_delete_records_the_removed_fields`: aserción de before/after (líneas 66–70). `test_a_password_never_reaches_the_log`: aserciones de ausencia de `password`, `secret` y `argon2id` y de tres entradas (líneas 82–85). `test_the_entry_belongs_to_the_callers_transaction`: aserción de rollback (líneas 96–97). `test_it_refuses_to_write_outside_a_transaction`: espera `LogicException` (líneas 101–106). El runner reporta 7 pruebas y 20 aserciones pasadas. Defecto: `recordUpdate` solo itera sobre `$after`, por lo que no registra campos eliminados; `app/Features/Audit/AuditService.php:54`. | FAIL | sí |
| C2 | Las dos operaciones de lectura cumplen A.6, son solo para admin, ofrecen filtros y paginación y no hay rutas de escritura. | `tests/Unit/Audit/AuditHttpTest.php`, `test_only_two_read_routes_exist`: aserción de las dos rutas GET y comprobaciones 405 para POST, PUT, PATCH y DELETE (líneas 37–45). `test_it_needs_a_token_and_the_admin_role`: aserciones 401/403 (líneas 48–55). `test_the_list_pages_sorts_and_links`: aserciones de orden, metadatos, enlaces y formato de fecha (líneas 67–78). `test_filters_narrow_the_list`: aserciones para filtros de tipo, entidad, actor, acción y fechas (líneas 98–106). `test_invalid_parameters_are_422_with_field_and_code`: casos negativos y aserción del error esperado (líneas 109–128). El runner reporta 9 pruebas y 69 aserciones pasadas. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; cubierto por el perfil completo, según el runner. |
| `sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php` | 0 | PASS; PHPUnit: 7 pruebas, 7 pasadas, 20 aserciones. |
| `sh scripts/check.sh one tests/Unit/Audit/AuditHttpTest.php` | 0 | PASS; PHPUnit: 9 pruebas, 9 pasadas, 69 aserciones. |

### Hallazgos

- **Bloqueante, C1.** `app/Features/Audit/AuditService.php:54`: `recordUpdate` solo recorre los campos de `$after`; si un campo existente en `$before` se elimina en `$after`, no aparece en `changes.before`. Esto incumple el registro de cambios de una actualización. **Impacto:** el historial omite eliminaciones de campos. **Siguiente acción: el Constructor** debe comparar la unión de claves de before y after, representar el valor ausente de forma consistente y añadir una prueba que cubra la eliminación de un campo.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; las salidas registradas son las adjuntas por el runner para el HEAD de entrega.
- El paquete no incluye el contenido de A.6; C2 se contrastó con las operaciones, filtros y controles visibles en el diff y sus pruebas.
- Gate propuesto: `V01-VERIFY` para confirmar que las entradas de auditoría de actualización reflejan también los campos eliminados, una vez corregido C1.

C1: FAIL  
C2: PASS

```json
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"FAIL","responsable":"constructor","evidencia":"app/Features/Audit/AuditService.php:54; recordUpdate solo recorre after y omite campos eliminados de before. Las pruebas adjuntas pasan, pero no cubren ese caso.","accion":"Comparar la unión de claves de before y after, definir la representación del valor ausente y añadir una prueba de actualización que elimine un campo."},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Audit/AuditHttpTest.php:37-45 verifica que solo existan las dos rutas GET y que los verbos de escritura respondan 405; líneas 48-55 comprueban autenticación y rol; líneas 67-78 y 98-128 cubren paginación, filtros y validación. El runner reportó código 0, 9 pruebas y 69 aserciones.","accion":"ninguno"}],"hallazgos":[{"id":"H1","criterio":"C1","bloqueante":true,"responsable":"constructor","detalle":"app/Features/Audit/AuditService.php:54: recordUpdate omite campos presentes en before pero eliminados de after. Registrar ese cambio y cubrirlo con una prueba."}]}
```
