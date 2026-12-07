# Separación de providers READ/WRITE en vCard

## Contrato

Las lecturas normales de perfil y vCard usan el `ConnectionProvider` de
consulta. Las operaciones de escritura y las lecturas bloqueantes usan el
`WriteConnectionProvider` contractual.

`consulta@localhost` permanece estrictamente de sólo lectura. No se resuelve
un `SELECT ... FOR UPDATE` concediendo privilegios adicionales a esa cuenta.

## GET sin efectos de escritura

`GET /perfil` y las lecturas GET relacionadas con la credencial no inicializan
una vCard inexistente. `VcardService::obtenerConfiguracionPrivada()` hace una
lectura normal y devuelve una estructura vacía/no inicializada cuando no hay
registro. La lista privada de productos también devuelve una lista vacía en
ese caso.

## Operaciones de escritura

Las acciones explícitas de escritura pueden llamar `asegurarVcard()`:

- configuración;
- privacidad;
- publicar/despublicar;
- agregar, actualizar, quitar o sincronizar productos.

El lock, la transacción, el INSERT y los UPDATE se ejecutan sobre la misma
PDO del provider de escritura. Los defaults de privacidad se consultan en esa
misma conexión mientras la transacción está abierta.

El mismo principio se aplica a perfil y fotografías: SELECT normal usa READ;
`FOR UPDATE`, INSERT, UPDATE y transacciones usan WRITE.

## Verificación y límites

La prueba DB-free verifica el cableado y las rutas de conexión sin abrir MySQL
ni SMTP. La prueba runtime de escritura requiere que
`r_erp_tickets_write@localhost` tenga explícitamente los permisos necesarios
sobre las tablas vCard/perfil; esta fase no concede grants. Si esos permisos
faltan, el runtime write debe detenerse y reportarse como bloqueado.
