# Mapa de Testigo

Testigo recibe avisos entre aplicaciones (webhooks), detecta por qué fallan y lo explica para el cliente, para soporte y para el programador.

La estructura sigue [ICM](https://github.com/RinDig/Interpretable-Context-Methodology): cada carpeta de trabajo tiene un `CONTEXT.md` que dice qué hay y qué cuidar. Las demás carpetas son las normales de Laravel.

## A dónde voy

| Quiero | Carpeta |
|---|---|
| Cambiar cómo se recibe, revisa o entrega un aviso | `app/Webhooks/` |
| Cambiar las explicaciones o la IA | `app/Explain/` |
| Cambiar los casos del banco de pruebas | `app/Demo/` |
| Cambiar pantallas, textos o estilos | `resources/` |
| Agregar o revisar pruebas | `tests/` |
| Cambiar accesos y ajustes | `config/testigo.php` y `.env` |

## El recorrido de un aviso

1. `app/Http/Controllers/WebhookController.php` lo recibe.
2. `app/Webhooks/ReceiveNotice.php` revisa la firma y los datos, y lo guarda, falle o no.
3. `app/Webhooks/DeliverNotice.php` lo entrega a la tienda, una sola vez.
4. `app/Explain/RuleExplainer.php` explica la falla.
5. Una persona corrige y reenvía desde el panel: `app/Webhooks/ResendNotice.php`.
