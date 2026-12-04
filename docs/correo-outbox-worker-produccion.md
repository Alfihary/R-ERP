# Worker productivo del outbox de correo

## Propósito

`bin/mail-outbox-worker.php` es el entrypoint productivo previsto para que
AwardSpace Crontab consuma el outbox de correo. No crea notificaciones, no
construye cuerpos de correo y no contiene lógica SMTP propia.

El flujo es:

`evento de negocio -> tickets_productos_correos PENDIENTE -> Crontab -> worker -> MailOutboxProcessor -> PHPMailerMailTransport -> SMTP`

## Contrato del runner

- Sólo CLI.
- Sólo acepta `APP_ENV=production`.
- No acepta argumentos de base de datos, DSN, credenciales ni batch.
- Usa la configuración productiva normal de `bootstrap/database.php`.
- Invoca únicamente `MailOutboxProcessor::process(10)`.
- No llama `processOne()` como flujo habitual.
- No crea outboxes.
- No abre rutas HTTP.
- Se ubica fuera de `public/`.

## Lock

El worker adquiere el lock MySQL `r_erp_mail_outbox_scheduler` mediante
`SELECT GET_LOCK(:lock_name, :lock_timeout)` con timeout de 3 segundos. Una
ejecución que encuentra el lock ocupado termina con `status=skipped_locked` y
exit code 0. El lock se libera mediante `SELECT RELEASE_LOCK(:lock_name)` en
`finally`.

La disponibilidad de `GET_LOCK()` y `RELEASE_LOCK()` debe confirmarse en el
hosting antes de configurar Crontab.

## Batch, stale y frecuencia

El batch es fijo en 10. El processor conserva el stale threshold de 15 minutos
y su recuperación de `ENVIANDO` antiguo a `ERROR`. El runner no duplica esta
lógica. La frecuencia propuesta es cada 5 minutos, sujeta a la frecuencia
mínima permitida por AwardSpace.

La duración operativa objetivo es menor o igual a 240 segundos. PHPMailer ya
usa un timeout SMTP de 20 segundos por intento; el batch limitado y el timeout
del runner reducen el riesgo de sobrepasar el intervalo stale. La capacidad de
interrupción efectiva del hosting todavía debe verificarse.

## Salida y códigos

La salida normal es un único JSON seguro con `status`, `processed`, `sent`,
`errors`, `skipped`, `recovered_stale`, `duration_seconds` y `lock_acquired`.
No se imprimen secrets, cuerpos, DSN ni listas completas de destinatarios.

Exit codes:

- `0`: ejecución completada, cola vacía, mensajes individuales gestionados como
  `ERROR`, o ejecución omitida por lock ocupado.
- `1`: guarda de entorno, bootstrap, DB, lock, processor o fallo operacional no
  gestionado.

## Reintentos y semántica

El processor conserva la elegibilidad de `PENDIENTE` y de `ERROR` con intentos
disponibles. No existe un segundo motor de retry. La semántica permanece
at-least-once: una interrupción después de la aceptación SMTP y antes de
`markSent` puede permitir un reintento posterior.

## Secrets

El runner no recibe credenciales SMTP por CLI. `smtp_secret_ref` continúa
resolviéndose dentro del flujo existente del processor mediante el mecanismo
runtime de entorno. Los valores no se imprimen.

## AwardSpace

AwardSpace Crontab aún no está configurado. El comando conceptual será:

```text
<php-cli-verificado> <project-root-verificado>/bin/mail-outbox-worker.php
```

Antes de configurar el cron deben verificarse en el panel y en el entorno real:

- disponibilidad de Crontab Settings;
- path y versión de PHP CLI;
- path absoluto y working directory;
- variables de entorno disponibles para cron;
- frecuencia mínima y timeout;
- captura de stdout/stderr;
- conexión MySQL;
- conexión SMTP saliente;
- disponibilidad de `GET_LOCK()`;
- permisos de lectura de bootstrap/vendor y escritura de logs privados si se
  habilitan.

No se debe usar el runner QA para producción ni añadir un endpoint HTTP mientras
PHP CLI por Crontab sea viable.
