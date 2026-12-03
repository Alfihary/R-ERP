# Política de notificaciones de resolución de Tickets de Producto

## Política vigente

Las resoluciones intermedias de partidas se registran en el ledger de eventos,
pero no generan correo al solicitante. Esto aplica a `PARTIDA_APROBADA` y
`PARTIDA_RECHAZADA` mientras existan partidas pendientes.

Cuando todas las partidas quedan resueltas, se crea un único outbox agregado:

- mezcla de aprobadas y rechazadas: `RESUELTO_PARCIAL`, evento
  `TICKET_RESUELTO_PARCIAL`, template `ticket_resolved`, subject
  `[R-ERP] Ticket {folio} resuelto parcialmente`;
- todas aprobadas: `APROBADO`, evento `TICKET_RESUELTO_TOTAL`, template
  `ticket_resolved`, subject `[R-ERP] Ticket {folio} aprobado`;
- todas rechazadas: `RECHAZADO`, evento `TICKET_RESUELTO_TOTAL`, template
  `ticket_resolved`, subject `[R-ERP] Ticket {folio} rechazado`.

La cancelación manual del ticket mantiene el estado `CANCELADO`, el evento
`TICKET_CANCELADO`, el template `ticket_cancelled` y el subject
`[R-ERP] Ticket {folio} cancelado`, con un único outbox.

Los códigos `line_approved` y `line_rejected` se conservan para compatibilidad
e histórico, pero no son notificaciones intermedias del flujo normal de
resolución.

## Trazabilidad y destinatarios

El ledger conserva siempre los eventos individuales de aprobación y rechazo.
La política de destinatarios centralizada no cambia; esta decisión sólo
determina cuándo se encola la notificación y qué subject corresponde al estado
agregado final.

La deduplicación existente continúa aplicándose al outbox agregado para evitar
duplicar el correo ante reintentos de la misma transición.
