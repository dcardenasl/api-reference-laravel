## Veredicto: PASS

**Tarea:** LV-3  
**Revisión:** 1  
**Baseline revisado:** `35b79599264090361fba23684ee6336fc603c86d..936116cf86b9637f16569685d39af2f0a079e69f`  
**Alcance:** autenticación HTTP, rotación y revocación de refresh tokens, y creación inicial idempotente del administrador.

### Contexto recibido

- Plan y aceptación: LV-3, plan v0.1 `docs/plan/2026-12-26-v0.1-implementacion.md`; tres criterios de aceptación.
- Diff y baseline: diff recibido para los archivos de Auth, rutas y pruebas; baseline inicial `35b79599264090361fba23684ee6336fc603c86d`; SHA revisado `936116cf86b9637f16569685d39af2f0a079e69f`.
- Contexto adicional del entorno QA: paquete limpio del runner; sin contexto adicional.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Login devuelve ambos tokens; credenciales incorrectas, desconocidas o inactivas producen el mismo 401 con `WWW-Authenticate: Bearer`; solo health, login y refresh son públicos; logout requiere token. | `tests/Unit/Auth/AuthHttpTest.php`, `test_login_returns_both_tokens`: aserciones de claves `access_token` y `refresh_token` (líneas 35–36); `test_bad_unknown_and_inactive_credentials_give_the_same_401`: `assertStatus(401)`, `assertSame('Bearer', ...)` y comparación del contenido (líneas 57–60); `test_only_health_login_and_refresh_are_public`: compara rutas públicas esperadas (línea 130); `test_logout_needs_an_access_token`: 401 sin token y 204 con Bearer válido (líneas 77–84). El runner reportó la suite con código 0 y 7/7 pruebas aprobadas. | PASS | no |
| C2 | Refresh bloquea la fila del token y lo rota; la reutilización revoca la familia y la revocación queda confirmada; solo se almacena SHA-256; JWT HS256 con firebase/php-jwt; contraseñas con argon2id. | `tests/Unit/Auth/AuthServiceTest.php`, `test_refresh_locks_the_token_row`: verifica SQL `for update` (línea 131); `test_refresh_reads_the_token_through_the_locking_query`: verifica que refresh usa la consulta con bloqueo (línea 146); `test_refresh_rotates_the_token_and_keeps_the_family`: token nuevo, fila revocada y misma familia (líneas 85–91); `test_reusing_a_refresh_token_revokes_the_family_and_the_revocation_is_committed`: no quedan filas activas tras reutilizar el token y el token sucesor también falla (líneas 101–103); `test_only_the_sha256_of_the_refresh_token_is_stored`: compara el hash almacenado con SHA-256 (línea 62); `test_the_access_token_is_an_hs256_jwt_with_sub_role_and_exp`: decodifica con `Key(..., 'HS256')` y verifica claims (líneas 73–77); `test_passwords_are_stored_with_argon2id`: verifica el prefijo del hash (línea 84). El runner reportó la suite con código 0 y 10/10 pruebas aprobadas. | PASS | no |
| C3 | Sin usuarios, un comando idempotente o paso de arranque crea el administrador usando `ADMIN_EMAIL` y `ADMIN_PASSWORD`. | `tests/Unit/Auth/AdminBootstrapTest.php`, `test_with_no_users_the_admin_is_created_from_the_environment`: ejecuta `auth:bootstrap-admin` y comprueba email, rol y contraseña validada (líneas 19–29); `test_it_is_idempotent_and_never_overwrites`: vuelve a ejecutar el comando y comprueba que no sobrescribe el usuario (líneas 40–50). El runner reportó la suite con código 0 y 4/4 pruebas aprobadas. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; perfil completo cubierto antes de QA, según el runner. |
| `sh scripts/check.sh one tests/Unit/Auth/AuthHttpTest.php` | 0 | PASS; phpunit: 7 pruebas aprobadas, 43 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AuthServiceTest.php` | 0 | PASS; phpunit: 10 pruebas aprobadas, 31 aserciones. |
| `sh scripts/check.sh one tests/Unit/Auth/AdminBootstrapTest.php` | 0 | PASS; phpunit: 4 pruebas aprobadas, 16 aserciones. |

### Hallazgos

- Ninguno.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; las salidas y códigos registrados son los adjuntados por el runner.
- No quedan puntos de aceptación sin verificar; no se propone gate `Vxx-VERIFY`.

C1: PASS  
C2: PASS  
C3: PASS

```json
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Auth/AuthHttpTest.php:35-36, 57-60, 77-84, 130; pruebas de tokens, credenciales, acceso público y logout; runner reportó código 0, 7/7 pruebas aprobadas.","accion":"ninguna"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Auth/AuthServiceTest.php:62, 73-77, 84-91, 101-103, 131, 146; pruebas de SHA-256, HS256, argon2id, rotación, reutilización y bloqueo; runner reportó código 0, 10/10 pruebas aprobadas.","accion":"ninguna"},{"id":"C3","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Auth/AdminBootstrapTest.php:19-29, 40-50; pruebas de creación inicial e idempotencia; runner reportó código 0, 4/4 pruebas aprobadas.","accion":"ninguna"}],"hallazgos":[]}
```
