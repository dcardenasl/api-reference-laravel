# Informe de QA de tarea

## Veredicto: PASS

**Tarea:** LV-4  
**Revisión:** 2  
**Baseline revisado:** `ab390f1b61de1a0ece9cc0d795466003948bf4e4..99aed071ed738d4c1576a867a3b68e095978f317`  
**Alcance:** servicio de auditoría y sus dos operaciones de lectura, según la aceptación de LV-4.

### Contexto recibido

- Plan y aceptación: `docs/plan/2026-12-26-v0.1-implementacion.md`; registrar create, update y delete dentro de la transacción del llamador, con actor y cambios y sin contraseñas; exponer dos lecturas de A.6 solo para admin, con filtros y paginación y sin rutas de escritura.
- Diff y baseline: diff entregado para `ab390f1b61de1a0ece9cc0d795466003948bf4e4..99aed071ed738d4c1576a867a3b68e095978f317`.
- Contexto adicional del entorno QA: revisión correctiva 2; el hallazgo previo H1 sobre campos eliminados se contrastó con el diff entregado.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | An audit service records create, update and delete inside the caller's transaction, with actor and changes, never a password; it exposes the method other features call. | `tests/Unit/Audit/AuditServiceTest.php`, `test_create_records_the_actor_and_the_new_fields`: aserciones de actor, acción, tipo, entidad y cambios; `test_update_keeps_only_the_changed_fields_with_the_same_keys`: aserción de cambios; `test_update_records_a_field_removed_or_added`: `assertSame` comprueba que el campo eliminado aparece en ambos lados con `null` donde falta; `test_delete_records_the_removed_fields`: aserción del antes y después; `test_a_password_never_reaches_the_log`: aserciones de ausencia de password, secretos y hash; `test_the_entry_belongs_to_the_callers_transaction`: comprueba rollback; `test_it_refuses_to_write_outside_a_transaction`: comprueba rechazo fuera de transacción. En `app/Features/Audit/AuditService.php:44-61`, la implementación recorre la unión de claves y registra los valores ausentes como `null`. Runner: prueba de servicio, código 0, 8 pruebas y 22 aserciones. | PASS | no |
| C2 | The two read operations follow A.6, admin only, with filters and paging; there are no write routes. | `tests/Unit/Audit/AuditHttpTest.php`, `test_only_two_read_routes_exist`: `assertSame` comprueba las dos rutas GET y aserciones de 405 para POST, PUT, PATCH y DELETE; `test_it_needs_a_token_and_the_admin_role`: aserciones 401 y 403; `test_the_list_pages_sorts_and_links`: aserciones de orden, metadatos y links; `test_filters_narrow_the_list`: aserciones para tipo, entidad, actor, acción y fechas; `test_invalid_parameters_are_422_with_field_and_code`: comprueba parámetros inválidos. Runner: prueba HTTP, código 0, 9 pruebas y 69 aserciones. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS, cubierto por el perfil completo según la salida adjunta. |
| `sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php` | 0 | PHPUnit pasó: 8 pruebas, 22 aserciones. |
| `sh scripts/check.sh one tests/Unit/Audit/AuditHttpTest.php` | 0 | PHPUnit pasó: 9 pruebas, 69 aserciones. |

### Hallazgos

- H1, C1, resuelto. El diff entregado recorre la unión de claves en `app/Features/Audit/AuditService.php:44-61`; `test_update_records_a_field_removed_or_added` comprueba explícitamente el campo eliminado y el añadido. Impacto corregido: el historial representa ambos cambios. Siguiente acción: ninguna.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; las salidas registradas son las adjuntas por el runner para el HEAD de entrega.
- El paquete no incluye el contenido de A.6; C2 se contrastó con las operaciones, filtros y controles visibles en el diff y sus pruebas.
- Gate propuesto: `V01-VERIFY` para confirmar en la verificación de versión que las entradas de auditoría de actualización reflejan también los campos eliminados.

C1: PASS  
C2: PASS

```json
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Audit/AuditServiceTest.php: test_update_records_a_field_removed_or_added comprueba con assertSame la representación de los campos eliminados y añadidos; tests de create, update, delete, contraseña y transacción también cubren las demás partes del criterio. app/Features/Audit/AuditService.php:44-61 compara la unión de claves. El runner adjuntó código 0, 8 pruebas y 22 aserciones.","accion":"ninguno"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Audit/AuditHttpTest.php: test_only_two_read_routes_exist comprueba las dos rutas GET y 405 para escrituras; test_it_needs_a_token_and_the_admin_role comprueba 401/403; test_the_list_pages_sorts_and_links, test_filters_narrow_the_list y test_invalid_parameters_are_422_with_field_and_code comprueban paginación, filtros y entradas inválidas. El runner adjuntó código 0, 9 pruebas y 69 aserciones.","accion":"ninguno"}],"hallazgos":[{"id":"H1","criterio":"C1","bloqueante":true,"responsable":"constructor","detalle":"Resuelto: app/Features/Audit/AuditService.php:44-61 recorre la unión de claves y tests/Unit/Audit/AuditServiceTest.php, test_update_records_a_field_removed_or_added, verifica campos eliminados y añadidos.","estado":"resuelto"}]}
```
