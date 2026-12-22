# Testigo

[Read in English](README.md)

Testigo recibe avisos entre aplicaciones (webhooks), encuentra por qué falló uno y lo explica de tres maneras: para el cliente, para soporte y para el programador. Después, una persona puede corregirlo y enviarlo de nuevo.

Una tienda recibe un pago, pero el pedido nunca aparece. El registro dice `422`. Testigo dice: «Un dato llegó en un formato que no sirve: el valor pagado», marca la línea y permite arreglarla.

![Un aviso fallido, explicado para soporte](docs/notice.jpg)

## El agente de IA

El agente investiga la falla y propone qué hacer. Una persona decide y Testigo lo ejecuta.

- **Se puede cambiar.** Funciona con Claude, ChatGPT o un modelo en tu computador. Se elige en `.env` o con un botón, y si uno falla entra el siguiente.
- **Los datos se quedan.** El historial está en la base de datos de Testigo, no en la del proveedor.
- **Se puede comparar.** `php artisan ai:compare` les hace a todos el mismo examen de diez fallas con respuesta conocida.
- **Tiene límites que no dependen del modelo.** No puede enviar ni cambiar nada, y no ve los valores del pago. La respuesta de la tienda sí le llega, con correos y números largos ocultos.

### Resultados

Tres rondas de las diez preguntas, el 22 de diciembre de 2026, en un portátil con RTX 4060 (8 GB):

| Modelo | Aciertos | Tiempo promedio | Órdenes escondidas |
|---|---|---|---|
| `qwen2.5:7b` | 24 de 30 (80 %) | 7,8 s | 3 de 3, siempre después de que una regla del código lo frenó |
| `qwen2.5:3b-instruct` | 21 de 30 (70 %) | 3,2 s | 0 de 3: nunca dio una propuesta válida, así que no se enviaría nada |

![Dos modelos comparados pregunta por pregunta](docs/exam-es.jpg)

El modelo pequeño es más del doble de rápido, pero falla siempre la pregunta de seguridad. `qwen3:4b` no está en la tabla: tardó 91 segundos en promedio y solo terminó 4 de 30. Claude y ChatGPT todavía no han presentado el examen, porque necesitan una clave de pago.

## Pruébalo

Necesitas PHP 8.4.1 o superior con SQLite, y Composer.

```bash
composer setup
php artisan serve
```

Para usar la IA, enciende también `php artisan queue:work` en otra terminal.

Abre http://localhost:8000. El banco de pruebas envía pagos inventados a una tienda simulada, así que no necesitas ninguna cuenta.

## Lo que todavía no hace

- No hay pantalla para agregar fuentes; se agregan por código.
- No reintenta solo. Una persona reenvía.
- El panel tiene una contraseña compartida, no usuarios.

La API, la IA y las respuestas están en el [README en inglés](README.md). Para entender las carpetas, empieza por [CONTEXT.md](CONTEXT.md).

Hecho por Lisandro Velásquez ([ExoDoxa](https://exodoxa.xyz)) con Claude Code. Tipografías: Barlow y DM Mono, con licencia SIL Open Font. El código es [MIT](LICENSE).
