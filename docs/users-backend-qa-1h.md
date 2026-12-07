# QA backend de Usuarios — USUARIOS-1H

## Base

- Rama: `jesus`
- Commit base: `6f4e9e7d9170d0ec106e8426cde2be9cd28c7eff`
- Alcance: backend, seguridad, contratos HTTP y pruebas DB-free.
- UI visual: no modificada.

## Resultado

La matriz de capacidades de Usuarios 1B–1G quedó validada:

- listado, detalle, alta, edición, estado y soft-delete;
- roles y permisos efectivos con roles de origen;
- scope multiempresa/multialmacén y contexto activo;
- cambio propio de contraseña y reset administrativo;
- lifecycle ACTIVE/INACTIVE/DELETED;
- historial administrativo paginado y sanitizado.

Las rutas HTTP finales mantienen AuthMiddleware, permisos por acción y CSRF global para POST. El cambio de contexto es session-only y rechaza combinaciones no autorizadas.

## Pruebas ejecutadas

Pasaron los tests DB-free de Usuarios 1B, 1C, 1D, 1E, 1F y 1G, además de separación de providers legacy, vCard, identidad de migración, error hardening y mail sin SMTP.

Las pruebas cubren atomicidad mediante rollback/harness, autorización, CSRF, protección del último ADMIN, auto-modificación, validación cross-company, revalidación de sesión, sanitización de secretos y límites/paginación.

## Invariantes

- READ: `consulta@localhost`.
- WRITE: `r_erp_tickets_write@localhost`.
- MIGRATION: `r_erp_migrator@localhost`.
- DML READ: `0`.
- Locks READ: `0`.
- Uso de MigrationConnectionProvider en aplicación: `0`.
- Mutaciones business persistidas durante QA: `0`.
- Cambios de schema, grants, DDL, migraciones y SMTP: `0`.

## Observaciones

No se detectaron bugs backend que requirieran corrección. Un test histórico de tickets requiere su runner `DatabaseTest` y no se ejecuta como script standalone; no pertenece al alcance de esta fase ni se modificó.

## Readiness

`READY_FOR_UI_DESIGN`
