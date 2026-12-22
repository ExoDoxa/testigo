# Pruebas

Corre todo con `php artisan test`. No usan internet ni gastan dinero: las respuestas de la IA son simuladas.

- `Feature/WebhookTest.php`: recepción, firmas, repetidos, entrega y API.
- `Feature/PanelTest.php`: pantallas en los dos idiomas, corrección, reenvío y contraseña.
- `Feature/ClaudeExplainerTest.php`: la IA, y que no reciba datos del cliente.
- `Unit/ExplainTest.php`: limpieza de datos y línea marcada.
