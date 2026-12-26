## Veredicto: PASS

**Tarea:** LV-13  
**Revisión:** 1  
**Baseline revisado:** `5120e1949eb81bcb14dcd5b3bbf6b2d2e792a75e..7d693dbd6e7ebd2d36dd92f923edd2cb15eb964f`  
**Alcance:** Recorte de nombres de categorías y productos al crear y actualizar, incluidos nombres en blanco y los casos de duplicado y límite de longitud descritos en la aceptación.

### Contexto recibido

- Plan y aceptación: LV-13, recortar nombres de categorías y productos antes de validar y almacenar.
- Diff y baseline: diff recibido contra el baseline `5120e1949eb81bcb14dcd5b3bbf6b2d2e792a75e`; SHA revisado `7d693dbd6e7ebd2d36dd92f923edd2cb15eb964f`.
- Contexto adicional del entorno QA: ninguno.

### Criterios de aceptación

| ID | Criterio | Evidencia directa | Resultado | Bloqueante |
|---|---|---|---|---|
| C1 | Category names are trimmed before validation and storage on create and update; blank is 422 and a padded duplicate is 409. | `tests/Unit/Category/CategoryTest.php`, `test_names_are_trimmed_before_validation_and_storage`: `assertJsonPath('name', str_repeat('a', 80))` comprueba el nombre recortado al crear; `assertStatus(422)` comprueba nombres en blanco al crear y actualizar; `assertStatus(409)` comprueba duplicados acolchados al crear y actualizar; `assertJsonPath('name', 'Toys')` comprueba el nombre actualizado y recortado. La suite adjunta reporta 7 pruebas y 80 aserciones aprobadas. | PASS | no |
| C2 | Product names are trimmed before validation and storage on create and update; blank is 422 and padded 120 letters pass. | `tests/Unit/Product/ProductTest.php`, `test_names_are_trimmed_before_validation_and_storage`: `assertJsonPath('name', $letters)` comprueba el nombre acolchado de 120 letras recortado al crear y actualizar; `assertStatus(422)` comprueba nombres en blanco al crear y actualizar; `assertJsonPath('name', 'Widget')` comprueba el recorte en actualización. La suite adjunta reporta 8 pruebas y 157 aserciones aprobadas. | PASS | no |

## Suites

| Comando | Código de salida | Resultado observado |
|---|---:|---|
| `sh scripts/check.sh` | 0 | PASS; perfil completo cubierto por el runner antes de QA. |
| `sh scripts/check.sh one tests/Unit/Category/CategoryTest.php` | 0 | PASS; PHPUnit reporta 7 pruebas aprobadas y 80 aserciones. |
| `sh scripts/check.sh one tests/Unit/Product/ProductTest.php` | 0 | PASS; PHPUnit reporta 8 pruebas aprobadas y 157 aserciones. |

### Hallazgos

Ninguno.

## Observaciones no bloqueantes

Ninguna.

## Límites y gates pendientes

- No ejecuté comandos; las suites y sus códigos de salida corresponden a las salidas adjuntas del runner.
- No quedan puntos de aceptación sin verificar; no se proponen gates `Vxx-VERIFY`.

C1: PASS  
C2: PASS

```dcl.qa/1
{"dcl":"qa/1","veredicto":"PASS","criterios":[{"id":"C1","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Category/CategoryTest.php, test_names_are_trimmed_before_validation_and_storage: asserts de 201 y name recortado al crear, 422 para blanco, 409 para duplicado acolchado al crear y actualizar, y respuesta actualizada con name Toys. Salida adjunta: 7 pruebas y 80 aserciones aprobadas.","accion":"ninguno"},{"id":"C2","resultado":"PASS","responsable":"ninguno","evidencia":"tests/Unit/Product/ProductTest.php, test_names_are_trimmed_before_validation_and_storage: asserts de name recortado de 120 letras al crear y actualizar, 422 para blanco al crear y actualizar, y respuesta actualizada con name Widget. Salida adjunta: 8 pruebas y 157 aserciones aprobadas.","accion":"ninguno"}],"hallazgos":[]}
```
