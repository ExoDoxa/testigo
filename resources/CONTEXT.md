# Pantallas

- `views/index.blade.php`: tablero con los dos tramos, filtros, búsqueda, lista y banco de pruebas.
- `views/show.blade.php`: un aviso, su explicación, la corrección de un solo dato, el editor JSON y la historia.
- `views/investigation.blade.php`: la propuesta de la IA dentro de un aviso y cómo llegó a ella.
- `views/ai.blade.php`: quién responde, el examen y lo que pasó en avisos reales.
- Textos: `lang/es/testigo.php` y `lang/en/testigo.php`.
- Estilos: `public/css/testigo.css`. No hay que compilar nada. Tiene modo claro y oscuro.
- Interacciones: `public/js/testigo.js`. Son extras: todo formulario y enlace debe funcionar sin JavaScript.

«Testigo» también es la luz de un tablero. Por eso cada estado es una luz: rojo por resolver, verde entregado, ámbar repetido. La luz siempre va con texto, para quien no distingue los colores.
