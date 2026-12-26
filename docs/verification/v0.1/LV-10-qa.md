## Veredicto: PASS

**Tarea:** LV-10  
**Revisión:** 1  
**Baseline revisado:** `d405f597c71fe368639e4d67177d4dbfd17e1334..ab6e9fbc62a2227e9820c3f29bdc35464b283c26`  
**Alcance:** Precisión UTC y microsegundos de `occurred_at`, y filtrado inclusivo con `from` y `to` iguales al valor devuelto.

### Contexto recibido

- Plan y aceptación: LV-10, precisión de `occurred_at`; prueba de integración para filtrar con límites iguales al valor devuelto.
- Diff y baseline: cambios en `app/Features/Audit/AuditService.php` y `tests/Unit/Audit/AuditHttpTest.php`; baseline inicial `d405f597c71fe368639e4d67177d4dbfd17e1334`, commit revisado `ab6e9fbc62a2227e9820c3f29bdc35464b283c26`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | `occurred_at` se devuelve en UTC conservando los microsegundos almacenados, de modo que filtrar con `from` y `to` iguales a los valores devueltos incluye esas entradas. Añadir una prueba de integración. | `tests/Unit/Audit/AuditHttpTest.php`, `test_occurred_at_keeps_its_microseconds_so_from_and_to_can_select_an_entry`: aserciones `assertSame('2026-12-21T10:00:00.123457Z', $list[1]['occurred_at'])`, `assertSame([$b], array_column($found, 'id'))` y `assertSame($at, $found[0]['occurred_at'])`. El diff muestra que la serialización usa `format(self::STORED)` y que el test filtra usando el valor devuelto como ambos límites. El runner reporta la prueba de aceptación con código 0 y 8 pruebas aprobadas. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; cubierto por el perfil completo. |
| `sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php` | 0 | PHPUnit: passed; 8 pruebas, 8 aprobadas, 22 aserciones. |

### Hallazgos

- Ninguno.

## Observaciones no bloqueantes

- El test de integración añadido está en `tests/Unit/Audit/AuditHttpTest.php`, mientras que el comando específico indicado en la aceptación ejecuta `tests/Unit/Audit/AuditServiceTest.php`. La salida adjunta del runner demuestra la ejecución de este último; el perfil completo terminó con código 0. El diff aporta la prueba de integración, pero las salidas adjuntas no identifican explícitamente que `AuditHttpTest.php` se haya ejecutado.

## Límites y gates pendientes

- No se ejecutaron comandos durante esta revisión. Se registran las salidas adjuntas del runner; no se atribuyen a esta revisión.
- No se propone gate: el criterio C1 tiene resultado mecánico PASS y la evidencia disponible del diff muestra la aserción de precisión y el filtro inclusivo.

C1: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Audit/AuditHttpTest.php, test_occurred_at_keeps_its_microseconds_so_from_and_to_can_select_an_entry: aserciones assertSame sobre el valor UTC con microsegundos, el ID encontrado por from/to iguales y el valor devuelto. El runner adjunta sh scripts/check.sh con código 0 y sh scripts/check.sh one tests/Unit/Audit/AuditServiceTest.php con código 0 (8 pruebas aprobadas, 22 aserciones).","accion":"ninguno"}],"hallazgos":[]}
```
