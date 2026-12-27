# Informe de QA de tarea

## Veredicto: PASS

**Tarea:** LV-5  
**Revisión:** 1  
**Baseline revisado:** `4f04fedb878446afe38d3446c65016fb2ca08f4b..59a9d7ab5ec6bff95883e669e39a2f50fcbff3b5`  
**Alcance:** Operaciones de usuarios, protección del último administrador, auditoría, perfil propio y autorización de rutas de administración.

### Contexto recibido

- Plan y aceptación: LV-5, plan [v0.1](docs/plan/2026-12-26-v0.1-implementacion.md); criterios C1 y C2 del paquete.
- Diff y baseline: diff entregado para el SHA revisado `59a9d7ab5ec6bff95883e669e39a2f50fcbff3b5`; baseline `4f04fedb878446afe38d3446c65016fb2ca08f4b`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Admin user operations follow A.6: no self demote, disable or delete; 409 rather than leave no active admin, locking admin rows FOR NO KEY UPDATE; writes are audited. | `tests/Unit/User/UserServiceTest.php`, `test_an_admin_cannot_demote_deactivate_or_delete_their_own_account`: asserts 409 for demotion, deactivation and deletion, and unchanged admin state. `test_the_last_active_admin_cannot_be_demoted_deactivated_or_deleted_by_another_admin`: asserts 409 for all three operations and one active admin remains. `test_the_admin_rows_are_locked_before_the_target_with_for_no_key_update`: asserts SQL contains `for no key update` and `order by "id"`. `test_a_demotion_reads_the_admins_and_then_the_target_through_the_locking_methods`: asserts call order `['admins', 'user']`. `test_writes_are_audited_without_the_password`: asserts create/update/delete actions and no password in audit changes. Runner output for `sh scripts/check.sh one tests/Unit/User/UserServiceTest.php`: exit 0, 12 tests passed, 60 assertions. | PASS | no |
| C2 | users/me reads and updates the profile; role, email or active are unknown fields; wrong current_password is 422; users get 403 on admin routes. Add tests/Integration/LastAdminTest.php with two mutual demotions. | `tests/Unit/User/UserHttpTest.php`, `test_me_reads_and_updates_the_profile`: asserts profile read/name update and successful password change. `test_me_rejects_role_email_and_active_as_unknown_fields`: asserts 422 and `unknown_field` for each field. `test_me_answers_422_for_a_wrong_current_password`: asserts 422, field `current_password`, code `invalid_value`. `test_users_get_403_on_every_admin_route_and_without_a_token_401`: asserts 403 for user requests to admin routes. `tests/Integration/LastAdminTest.php`, `test_two_mutual_demotions_leave_one_active_admin`: asserts statuses `[200, 409]` and one active admin remains. Runner output for `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php`: exit 0, 8 tests passed, 98 assertions. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; runner indica que el perfil completo cubrió la aceptación. |
| `sh scripts/check.sh one tests/Unit/User/UserServiceTest.php` | 0 | PASS; 12 tests passed, 60 assertions. |
| `sh scripts/check.sh one tests/Unit/User/UserHttpTest.php` | 0 | PASS; 8 tests passed, 98 assertions. |

### Hallazgos

- Ninguno.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; el informe se basa en el diff y las salidas adjuntas por el runner.
- No queda ningún punto de aceptación sin verificar; no se propone gate `Vxx-VERIFY`.

C1: PASS  
C2: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/User/UserServiceTest.php: las aserciones de test_an_admin_cannot_demote_deactivate_or_delete_their_own_account, test_the_last_active_admin_cannot_be_demoted_deactivated_or_deleted_by_another_admin, test_the_admin_rows_are_locked_before_the_target_with_for_no_key_update, test_a_demotion_reads_the_admins_and_then_the_target_through_the_locking_methods y test_writes_are_audited_without_the_password; salida del runner: sh scripts/check.sh one tests/Unit/User/UserServiceTest.php, código 0, 12 tests y 60 assertions.","accion":"ninguno"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/User/UserHttpTest.php: las aserciones de test_me_reads_and_updates_the_profile, test_me_rejects_role_email_and_active_as_unknown_fields, test_me_answers_422_for_a_wrong_current_password y test_users_get_403_on_every_admin_route_and_without_a_token_401; tests/Integration/LastAdminTest.php: test_two_mutual_demotions_leave_one_active_admin comprueba [200, 409] y un admin activo; salida del runner para UserHttpTest: código 0, 8 tests y 98 assertions.","accion":"ninguno"}],"hallazgos":[]}
```
