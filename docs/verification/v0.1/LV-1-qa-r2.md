# Informe de QA de tarea

## Veredicto: FAIL

**Tarea:** LV-1  
**Revisión:** r2  
**Baseline revisado:** `eb79402da7e1f6b5046001a0b0552e7e847debdc..988b4332649df2013501b00fa38bdb9876184342`  
**Alcance:** Migración y configuración de base de datos, endpoint de salud y validación de configuración JWT.

### Contexto recibido

- Plan y aceptación: LV-1, esquema, configuración y salud; criterios C1 y C2.
- Diff y baseline: diff entregado frente al baseline `eb79402da7e1f6b5046001a0b0552e7e847debdc`; SHA revisado `988b4332649df2013501b00fa38bdb9876184342`.
- Contexto adicional del entorno QA: paquete limpio; no se recibió revisión previa consolidada.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | La migración crea las tablas, restricciones e índices únicos con `lower()` de `reference-schema.sql`, además de `queue_jobs` para la cola Laravel; `DATABASE_URL` configura la conexión. | `tests/Unit/SchemaTest.php::test_the_migration_contains_every_statement_of_the_reference_schema` (líneas 28–36), aserciones `assertCount(18, $statements)` y `assertStringContainsString($statement, $migration)`; `test_the_reference_schema_has_the_tables_checks_and_lower_unique_indexes` (líneas 39–51), aserciones de tablas, checks e índices; `test_the_laravel_queue_uses_the_queue_jobs_table` (líneas 53–56); `test_the_connection_is_configured_with_database_url` (líneas 58–61). El runner reporta las suites con código 0. | PASS | no |
| C2 | `GET /api/v1/health` devuelve 200 y `{"status":"ok"}` sin token; el chequeo de inicio rechaza un `JWT_SECRET` de menos de 32 caracteres; la configuración viene de las variables A.7. | `tests/Unit/HealthTest.php::test_health_answers_ok_without_a_token` (línea 18), `assertOk()` y `assertExactJson(['status' => 'ok'])`; `test_a_jwt_secret_under_32_characters_is_rejected` (líneas 21–25); `test_the_application_does_not_boot_with_a_short_jwt_secret` (líneas 37–41); `test_settings_come_from_the_annex_variables_with_their_defaults` (líneas 43–49). Sin embargo, la aserción de configuración solo comprueba valores del entorno de test y valores por defecto, no que se carguen las variables A.7 cuando estas se configuran. `app/Common/reference.php:9-13` las lee, pero la prueba no demuestra esa carga. | FAIL | sí |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; cubierto por el perfil completo, según la salida adjunta. |
| `sh scripts/check.sh one tests/Unit/SchemaTest.php` | 0 | PHPUnit: 4 pruebas aprobadas, 36 aserciones. |
| `sh scripts/check.sh one tests/Unit/HealthTest.php` | 0 | PHPUnit: 6 pruebas aprobadas, 11 aserciones. |

### Hallazgos

- **Bloqueante, C2.** Evidencia: `tests/Unit/HealthTest.php:43-49`; la prueba solo compara los valores que ya tiene la configuración, sin establecer valores A.7 distintos y comprobar que se carguen. Impacto: el criterio de configuración desde variables A.7 no queda comprobado. **Siguiente acción: el Constructor** debe añadir una prueba que establezca las variables A.7 y verifique que se reflejen en `reference`, y corregir la carga si la prueba lo detecta.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No se ejecutaron comandos durante esta revisión. Las suites y sus códigos se registran únicamente según las salidas adjuntas del runner.
- No se recibió salida de `tests/Integration/HealthTest.php`; su comportamiento de integración no se declara verificado. Proponer el gate `V01-VERIFY` para comprobar la prueba de integración de salud y migración antes del cierre de versión.

C1: PASS  
C2: FAIL

```dcl.qa/1
{"dcl":"qa/1","veredicto":"FAIL","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/SchemaTest.php:28-61; las pruebas verifican las sentencias del esquema, tablas, checks, índices lower únicos, tabla queue_jobs y DATABASE_URL; el runner adjunta código 0 y 4 pruebas aprobadas.","accion":"ninguna"},{"id":"C2","resultado":"FAIL","responsable":"constructor","evidencia":"tests/Unit/HealthTest.php:43-49; la prueba solo comprueba valores actuales y defaults, no demuestra que variables A.7 configuradas se carguen en reference.","accion":"Añadir una prueba que establezca variables A.7 y compruebe sus valores cargados; corregir la carga si falla."}],"hallazgos":[{"id":"H1","criterio":"C2","bloqueante":true,"responsable":"constructor","detalle":"La prueba de configuración no demuestra que variables A.7 configuradas se carguen. tests/Unit/HealthTest.php:43-49. Añadir cobertura de carga con variables configuradas y corregir el código si hace falta."}]}
```
