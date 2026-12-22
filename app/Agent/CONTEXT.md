# El agente que investiga

Mira un aviso fallido con herramientas de lectura y propone una acción. Una persona decide y Testigo la ejecuta.

| Archivo | Qué hace |
|---|---|
| `Facts.php` | Todo lo que la IA puede saber del aviso. Es la frontera de privacidad |
| `Action.php` | La lista cerrada de acciones posibles |
| `Investigator.php` | El ciclo: preguntar, usar herramientas, proponer. Tiene las reglas que ninguna IA puede saltarse |
| `Exam.php` | Diez casos con respuesta conocida, para comparar modelos |

## Reglas

- El agente no tiene herramientas que envíen o cambien algo. No se las des.
- La IA dice «convierte este dato». El valor lo calcula `FieldFix`, no la IA.
- Lo que no puede fallar va en `objection()`, no en las instrucciones. Un modelo puede ignorar una instrucción.
- Si cambias las instrucciones, las herramientas o las reglas, sube `VERSION` y repite `php artisan ai:compare`.
- Si la IA se equivoca con un aviso real, agrega ese caso a `Exam.php`, sin datos del cliente.

Cada trabajo queda en la tabla `ai_runs`: qué miró, qué propuso, qué se le frenó, cuánto costó y qué decidió la persona.
