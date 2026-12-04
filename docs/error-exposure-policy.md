# Política de exposición de errores

## Producción

Las excepciones inesperadas deben responder HTTP 500 con únicamente:

- `Error interno del servidor`
- `No fue posible completar la solicitud.`
- una referencia corta y aleatoria para correlacionar el incidente, si está disponible

Nunca se muestran al navegador la clase de excepción, SQLSTATE, SQL, usuario de
base de datos, tabla, rutas físicas, archivo, línea, stack trace, DSN, secretos,
tokens, cookies ni cuerpos de solicitud.

`APP_ENV=production` domina sobre `APP_DEBUG`: una combinación inconsistente no
puede habilitar detalles técnicos en la respuesta HTTP.

## Desarrollo y pruebas

`APP_DEBUG=true` puede mostrar diagnóstico técnico controlado para facilitar el
desarrollo. El diagnóstico se construye por campos y no convierte el Throwable
directamente a string. Los valores que parezcan passwords, secrets, tokens,
autorización, DSN, SMTP o credenciales de base de datos se reemplazan por
`[REDACTED]`.

## Logging

El handler registra un resumen estructurado con referencia, método, ruta, clase,
código, mensaje sanitizado, archivo y línea. El log usa `error_log()` y no
incluye credenciales, secretos, tokens, DSN, cuerpos ni payloads completos.
La configuración del hosting debe dirigir ese canal a un destino privado con
retención y rotación controladas.

## Seguridad de la respuesta

Los errores del pipeline conservan HTTP 500 y los headers de seguridad:
CSP, Permissions-Policy, Referrer-Policy, X-Content-Type-Options y
X-Frame-Options. El fallback temprano de `public/index.php` mantiene una
respuesta genérica y sus headers defensivos.
