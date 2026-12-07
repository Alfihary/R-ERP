# Identidad separada para migraciones

El tooling de esquema debe usar una cuenta dedicada y nunca las cuentas de la
aplicación.

## Configuración

La configuración usa las variables `APP_DB_HOST`, `APP_DB_PORT` y
`APP_DB_NAME`, junto con:

- `APP_DB_MIGRATION_USER`
- `APP_DB_MIGRATION_PASSWORD`

Las credenciales no se incluyen en esta documentación ni en `.env.example`.
El `.env` real debe ser configurado por el operador autorizado y no debe
subirse al repositorio.

## Identidad y privilegios

`database/console.php` construye exclusivamente
`MigrationConnectionProvider`. La identidad efectiva debe ser la cuenta local
configurada para migraciones, por ejemplo `r_erp_migrator@localhost`.

La consola rechaza `consulta` y `r_erp_tickets_write`, valida `CURRENT_USER()`
y revisa `SHOW GRANTS` antes de ejecutar cualquier comando. Para el esquema de
reconciliación se requieren `SELECT`, `CREATE`, `ALTER`, `INDEX`, `REFERENCES`
e `INSERT`. No se requieren `DROP`, `DELETE`, `UPDATE`, `GRANT OPTION` ni
`ALL PRIVILEGES`.

## Separación

- `consulta@localhost`: lecturas de la aplicación.
- `r_erp_tickets_write@localhost`: DML de la aplicación.
- `r_erp_migrator@localhost`: tooling de migraciones únicamente.

El provider de migración no se registra en el bootstrap normal de controllers,
services o repositories.

Esta fase no ejecuta migraciones, no crea tablas y no modifica la base de datos.
