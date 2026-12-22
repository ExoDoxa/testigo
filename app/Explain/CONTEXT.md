# Explicar la falla

| Archivo | Qué hace |
|---|---|
| `RuleExplainer.php` | Llena las plantillas de `lang/`. Gratis y siempre disponible |
| `AiExplainer.php` | Pide a la IA una redacción mejor. Es opcional |
| `Redactor.php` | Quita los datos del cliente antes de llamar a la IA |
| `PayloadLines.php` | Marca en rojo la línea con el problema |

Las reglas deciden qué pasó. La IA solo cambia la redacción; no diagnostica.

La IA se usa con un botón, nunca sola. Si falla, queda la explicación de las reglas. Nada se envía al cliente: una persona aprueba el texto y lo copia.
