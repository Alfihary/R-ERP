# Identificador público de Tickets de Producto

## 1. Decisión

Tickets de Producto utiliza dos identificadores con responsabilidades distintas:

- `ticket_producto.id` es el identificador interno y la PK numérica.
- `ticket_producto.folio` es el identificador público y legible para usuarios.

Esta decisión queda cerrada. Sólo debe revertirse por un defecto real o por un
cambio arquitectónico aprobado explícitamente.

## 2. Motivación

El flujo principal de Tickets de Producto no debe exponer IDs técnicos cuando
existe un folio documental visible para el usuario. El folio ofrece URLs más
legibles y mantiene consistencia entre el listado, el detalle y los CTA de
correo. También coincide con el identificador que el negocio ya reconoce en
comunicaciones y documentos.

El folio no es un mecanismo de seguridad. La autorización no depende de ocultar
el ID ni de que el folio sea difícil de adivinar; depende de autenticación,
permisos y alcance operativo.

## 3. Contrato de folio

El formato público es:

```text
PREFIJO-NNNNNN
```

La expresión regular contractual es:

```text
^[A-Z0-9]+-[0-9]{6}$
```

La longitud válida es de 9 a 30 caracteres. El folio es obligatorio y su
unicidad es global en `tickets_productos`.

La tabla tiene el índice único:

```text
UNIQUE KEY uq_tickets_productos_folio (folio)
```

Ejemplos válidos:

- `BO-000065`
- `QASMTP-000005`

Los folios no pueden ser puramente numéricos.

## 4. Ruta canónica

El detalle público canónico utiliza:

```text
GET /tickets/productos/folio/{folio}
```

Ejemplo:

```text
/tickets/productos/folio/BO-000065
```

La ruta canónica valida el folio, busca el ticket por el valor exacto y aplica
el mismo control de autenticación, permisos y alcance que el detalle interno.

## 5. Compatibilidad legacy

La ruta anterior se mantiene temporalmente:

```text
GET /tickets/productos/{id}
```

No fue eliminada. Primero valida la existencia del ticket y el acceso autorizado
por scope; después redirige a la URL canónica por folio. No se redirige antes de
la autorización y no se permite enumerar tickets adicionales.

Ejemplo:

```text
/tickets/productos/357
-> /tickets/productos/folio/BO-000065
```

La ruta por folio está declarada antes del comodín legacy para evitar colisiones
con `/crear`, `{id}` y las rutas de acciones.

## 6. Identificador interno

`ticket_producto.id` continúa siendo:

- la PK de `tickets_productos`;
- el valor de las FK internas;
- el identificador usado por repositories y services cuando una operación
  interna necesita una identidad numérica;
- el valor técnico que puede viajar en contratos internos de backend.

La implementación no reemplaza masivamente los IDs en services o repositories.
Agrega un lookup mínimo por folio para la entrada pública y conserva los
contratos internos existentes.

## 7. Mutaciones

Las acciones POST pueden continuar usando el ID interno en sus form actions:

- aprobar partida;
- rechazar partida;
- agregar comentarios;
- cargar adjuntos;
- cancelar el ticket.

Estas acciones siguen protegidas por:

- `AuthMiddleware`;
- `PermissionMiddleware`;
- `UserScopeService`;
- protección CSRF.

Después de una mutación exitosa, el redirect visible regresa a la ruta canónica
por folio. La descarga de adjuntos conserva su contrato protegido por ID
interno porque no es la URL pública principal.

## 8. Listado

Los enlaces `Ver detalle` del listado de Tickets de Producto usan el folio:

```text
/tickets/productos/folio/{folio}
```

Las vistas no deben introducir nuevos enlaces públicos de detalle basados en el
ID numérico.

## 9. Creación

Después de crear un ticket, el redirect visible final usa el folio que ya está
disponible en el resultado del service:

```text
/tickets/productos/folio/{folio}
```

No se requiere una consulta adicional únicamente para reconstruir un folio ya
devuelto por la creación.

## 10. Correo

El CTA de Tickets de Producto se construye con el folio:

```text
APP_URL + "/tickets/productos/folio/{folio}"
```

No debe construirse como:

```text
APP_URL + "/tickets/productos/{id}"
```

El `ticket_id` puede conservarse dentro del payload y de los contratos internos
que lo necesiten, pero no debe utilizarse como identificador público del CTA.
`APP_URL` proviene de la configuración del entorno; no se hardcodea ningún host.

## 11. Autorización

El folio no es secreto. La seguridad depende de:

- autenticación;
- permisos de la acción;
- alcance operativo por empresa y almacén.

Una persona autenticada con un folio válido pero fuera de su scope debe recibir
el mismo comportamiento seguro que al consultar por ID. Un folio inexistente o
con formato inválido no debe revelar información del sistema.

## 12. No colisión

Los folios no pueden ser puramente numéricos y cumplen el formato con prefijo,
guion y seis dígitos. Por ello, la ruta explícita `/folio/{folio}` no colisiona
con:

- `/tickets/productos/crear`;
- `/tickets/productos/{id}`;
- `/tickets/productos/{id}/...`.

El orden de rutas mantiene la variante canónica antes del comodín legacy.

## 13. Evidencia de validación

La implementación fue validada con los siguientes resultados:

```text
TICKET_FOLIO_UNIQUE=true
DUPLICATE_FOLIO_COUNT=0
ROUTE_COLLISION_TEST_PASS=true
QA_FOLIO_ROUTE_TEST_PASS=true
FOLIO_AUTHORIZATION_TEST_PASS=true
FOLIO_SCOPE_TEST_PASS=true
LEGACY_ID_COMPATIBILITY_TEST_PASS=true
MAIL_FOLIO_CTA_TEST_PASS=true
```

La prueba manual en navegador confirmó:

```text
legacy ID: /tickets/productos/357
redirect:  /tickets/productos/folio/BO-000065
```

También se confirmó la ruta canónica con el folio QA:

```text
/tickets/productos/folio/QASMTP-000005
```

La implementación quedó registrada en el commit:

```text
a44377ebc45ca22996a92e68ba27e5aeb5fd8c43
feat(tickets): use folio as public ticket identifier
```

## 14. Regla de mantenimiento

Las nuevas vistas y enlaces de Tickets de Producto deben usar el folio como
identificador público. Los nuevos CTA de correo también deben usar la ruta
canónica por folio.

No introducir nuevos enlaces públicos por ID numérico. Los IDs internos siguen
permitidos dentro del backend y en acciones POST cuando el contrato interno lo
requiera, siempre con autenticación, permisos, scope y CSRF según corresponda.

Si se añade una nueva ruta pública para consultar un Ticket de Producto, debe
preferirse la forma canónica:

```text
/tickets/productos/folio/{folio}
```
