# Usuarios UI-2 — implementación

Base: `74091f81d2b19015a62cfcd3d2dda16391420a4b` (o un descendiente legítimo).

## Alcance

- Listado, filtros GET, paginación y acciones condicionadas por lifecycle/permisos.
- Formularios de alta y edición con roles dinámicos y scope jerárquico empresa → almacenes.
- Detalle, permisos efectivos de sólo lectura, seguridad e historial paginado.
- Selector global de empresa/almacén conectado a `POST /app/contexto`.

## Decisiones de integración

- Las vistas reutilizan el layout, helpers, clases y temas existentes del ERP.
- El HTML de Stitch no se copia; sólo se conserva la jerarquía visual aprobada.
- No se agregan Tailwind CDN, Google Fonts, Material Symbols externos ni datos de demostración.
- Las reglas de autorización, CSRF, lifecycle, scope y sesiones permanecen en backend.
- Passwords, tokens, hashes y secretos no se repueblan ni se imprimen.
- El scope se envía con `scope_assignments[company_id][]=warehouse_id`.

## Responsive y temas

Las tablas mantienen overflow horizontal, los formularios se apilan en pantallas estrechas y las pestañas permiten desplazamiento horizontal. Los estilos nuevos están encapsulados en `users-ui.css` y consumen variables del sistema de temas existente.

## Verificación

- Test DB-free: `database/tests/users_ui_2_implementation_db_free_test.php`.
- Sin migraciones, DML, SMTP ni cambios de esquema.
- Cualquier regresión de backend debe ejecutarse con los runners existentes antes de cerrar la fase.

## Blockers

Ninguno conocido al documentar esta implementación; la validación final debe confirmar lint, diff, pruebas UI y regresiones existentes.
