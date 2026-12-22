# Recibir, revisar y entregar

| Archivo | Qué hace |
|---|---|
| `ReceiveNotice.php` | Entrada de todo aviso |
| `Signature.php` | Comprueba quién lo mandó |
| `PayloadChecker.php` | Compara el aviso con las reglas de la fuente |
| `DeliverNotice.php` | Entrega sin repetir y guarda el intento |
| `ResendNotice.php` | Reenvío hecho por una persona |
| `FieldFix.php` | Corrige un dato sin editar JSON. Rechaza «247.000» porque PHP lo leería como 247 |
| `Diagnosis.php` | Lista de fallas y la respuesta que recibe quien envía |
| `Destinations/` | Tienda simulada o dirección real |

**Para agregar una falla nueva:** súmala en `Diagnosis.php`, detéctala en `PayloadChecker.php`, escribe sus textos en `lang/es` y `lang/en`, y agrega una prueba.

**Cuidado:** si la tienda procesa un aviso pero su respuesta no llega, Testigo lo marca como fallido. Un reenvío puede repetirlo, así que la tienda también debe revisar el `id`.
