# Testigo

[Read in English](README.md)

Testigo recibe avisos entre aplicaciones (webhooks), encuentra por qué falló uno y lo explica de tres maneras: para el cliente, para soporte y para el programador. Después, una persona puede corregirlo y enviarlo de nuevo.

Una tienda recibe un pago, pero el pedido nunca aparece. El registro dice `422`. Testigo dice: «Un dato llegó en un formato que no sirve: el valor pagado», marca la línea y permite arreglarla.

![Un aviso fallido, explicado para soporte](docs/notice.jpg)

## Pruébalo

Necesitas PHP 8.4.1 o superior con SQLite, y Composer.

```bash
composer setup
php artisan serve
```

Abre http://localhost:8000. El banco de pruebas envía pagos inventados a una tienda simulada, así que no necesitas ninguna cuenta.

## Lo que todavía no hace

- No hay pantalla para agregar fuentes; se agregan por código.
- No reintenta solo. Una persona reenvía.
- El panel tiene una contraseña compartida, no usuarios.

La API, la IA y las respuestas están en el [README en inglés](README.md). Para entender las carpetas, empieza por [CONTEXT.md](CONTEXT.md).

Hecho por Lisandro Velásquez ([ExoDoxa](https://exodoxa.xyz)) con Claude Code. Tipografías: Barlow y DM Mono, con licencia SIL Open Font. El código es [MIT](LICENSE).
