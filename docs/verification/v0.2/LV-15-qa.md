## Veredicto: PASS

**Tarea:** LV-15  
**Revisión:** 1  
**Baseline revisado:** `4b23fe1c8b6a4f707fa3fd30bb32e2aa2b065ff0..77c2b6e3f17224b241ff5eec995614aba9854183`  
**Alcance:** Validación del límite de `q` en las listas cubiertas por el plan y los cambios de `CHANGELOG.md`, `app/` y `tests/`.

### Contexto recibido

- Plan y aceptación: `LV-15`, aceptación C1: `q` de más de 200 puntos de código debe responder 422 `too_long` en cada lista; 200 debe aceptarse.
- Diff y baseline: diff recibido contra el baseline asignado automáticamente; SHA revisado `77c2b6e3f17224b241ff5eec995614aba9854183`.
- Contexto adicional del entorno QA: paquete limpio del runner. No se ejecutaron comandos en esta revisión.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | `q` de más de 200 puntos de código es 422 `too_long` en cada lista y 200 se acepta. | `tests/Unit/Common/ContractRulesTest.php`, `test_q_of_200_code_points_is_accepted`: `assertSame(...)` comprueba que 200 caracteres multibyte se aceptan. `test_q_longer_than_200_code_points_is_too_long`: las aserciones `assertSame(422, $e->status)`, `assertSame('q', ...)` y `assertSame('too_long', ...)` comprueban el error para entradas ASCII, multibyte y emoji de 201 puntos; el proveedor incluye categorías, usuarios, productos y auditoría. El parser en `app/Common/ListQuery.php` usa `mb_strlen(..., 'UTF-8')` y aplica el límite de 200. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; perfil completo ejecutado por el runner. |
| `sh scripts/check.sh one tests/Unit/Common/ContractRulesTest.php` | 0 | PASS; PHPUnit: 8 pruebas, 8 aprobadas, 40 aserciones. |

### Hallazgos

- Ninguno.

## Observaciones no bloqueantes

- Ninguna.

## Límites y gates pendientes

- No se ejecutaron comandos durante esta revisión. Las salidas registradas corresponden a ejecuciones adjuntas por el runner.
- Ningún punto de aceptación quedó sin verificar; no se propone gate `Vxx-VERIFY`.

C1: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Common/ContractRulesTest.php, test_q_of_200_code_points_is_accepted: assertSame(...) acepta 200; test_q_longer_than_200_code_points_is_too_long: assertSame(422, $e->status), assertSame('q', ...) y assertSame('too_long', ...), con proveedor para categorías, usuarios, productos y auditoría. La suite adjunta sh scripts/check.sh one tests/Unit/Common/ContractRulesTest.php terminó con código 0 (8 pruebas, 40 aserciones).","accion":"Ninguna"}],"hallazgos":[]}
```
