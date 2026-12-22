# Conexión con los modelos de IA

Aquí está lo único que cambia entre Claude, ChatGPT y un modelo local. El resto de Testigo no sabe cuál responde.

| Archivo | Qué hace |
|---|---|
| `AiModel.php` | El contrato: un turno de conversación con herramientas |
| `AnthropicModel.php` | Traduce el contrato a Claude |
| `OpenAiModel.php` | Lo traduce al formato de OpenAI, que Ollama también entiende |
| `Models.php` | Lee `config/testigo.php`, ordena los proveedores y calcula el costo |
| `Turn.php` | Lo que dijo el modelo, en nuestro formato |

## Agregar un proveedor

- **Si habla el formato de OpenAI (Responses):** agrega una entrada en `connections` de `config/testigo.php`. No hay que programar.
- **Si no:** crea otra clase con el contrato `AiModel` y súmala a `Models::get()` y a la lista de `tests/Feature/AiTest.php`.

Después corre `php artisan ai:compare nombre` antes de ponerlo primero.

## Cuidado

- La conversación se guarda aquí y se envía completa. No uses la memoria del proveedor: ataría los datos a él.
- `Turn::$raw` es del proveedor y se le devuelve sin tocar. No lo guardes en la base de datos.
