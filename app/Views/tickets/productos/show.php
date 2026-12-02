<?php

declare(strict_types=1);

use App\Support\Security\CsrfTokenService;

if (!$csrf instanceof CsrfTokenService || !is_array($ticket ?? null) || !is_array($errors ?? null)) {
    throw new RuntimeException('Product ticket detail data is incomplete.');
}

$ticketId = (string) ($ticket['id'] ?? '');
$partidas = is_array($ticket['partidas'] ?? null) ? $ticket['partidas'] : [];
$eventos = is_array($ticket['eventos'] ?? null) ? $ticket['eventos'] : [];
$comentarios = is_array($ticket['comentarios'] ?? null) ? $ticket['comentarios'] : [];
$adjuntos = is_array($ticket['adjuntos'] ?? null) ? $ticket['adjuntos'] : [];
$estadoTicket = (string) ($ticket['estado'] ?? '');
$permissions = is_array($permissions ?? null) ? $permissions : [];
$approvalCatalogs = is_array($approvalCatalogs ?? null) ? $approvalCatalogs : [];
$approvalSatUnits = is_array($approvalCatalogs['sat_units'] ?? null) ? $approvalCatalogs['sat_units'] : [];
$approvalSatKeys = is_array($approvalCatalogs['sat_keys'] ?? null) ? $approvalCatalogs['sat_keys'] : [];
$canResolve = ($permissions['canResolve'] ?? false) === true;
$canCancel = ($permissions['canCancel'] ?? false) === true;
$canViewAttachments = ($permissions['canViewAttachments'] ?? false) === true;
$canCreateAttachments = ($permissions['canCreateAttachments'] ?? false) === true;
$canCreateComments = ($permissions['canCreateComments'] ?? false) === true;
$canResendEmail = ($permissions['canResendEmail'] ?? false) === true;
$canViewEvents = ($permissions['canViewEvents'] ?? false) === true;
$isCancelled = $estadoTicket === 'CANCELADO';

$ticketStates = [
    'EN_REVISION' => 'En revisión',
    'RESUELTO_PARCIAL' => 'Resuelto parcialmente',
    'APROBADO' => 'Aprobado',
    'RECHAZADO' => 'Rechazado',
    'CANCELADO' => 'Cancelado',
];
$lineStates = ['EN_REVISION' => 'En revisión', 'APROBADA' => 'Aprobada', 'RECHAZADA' => 'Rechazada'];
$eventLabels = [
    'TICKET_CREADO' => 'Ticket creado',
    'PARTIDA_APROBADA' => 'Partida aprobada',
    'PARTIDA_RECHAZADA' => 'Partida rechazada',
    'TICKET_APROBADO' => 'Ticket aprobado',
    'TICKET_RECHAZADO' => 'Ticket rechazado',
    'TICKET_CANCELADO' => 'Ticket cancelado',
    'COMENTARIO_AGREGADO' => 'Comentario agregado',
    'ADJUNTO_CARGADO' => 'Archivo adjuntado',
];
$formatValue = static fn (mixed $value): string => trim((string) ($value ?? '')) !== '' ? (string) $value : '—';
$statusLabel = static function (string $status) use ($ticketStates): string {
    return $ticketStates[$status] ?? ($status !== '' ? ucwords(strtolower(str_replace('_', ' ', $status))) : 'Sin estado');
};
$lineStatusLabel = static function (string $status) use ($lineStates): string {
    return $lineStates[$status] ?? ($status !== '' ? ucwords(strtolower(str_replace('_', ' ', $status))) : 'Sin estado');
};
$eventLabel = static function (string $event) use ($eventLabels): string {
    return $eventLabels[$event] ?? ($event !== '' ? ucwords(strtolower(str_replace('_', ' ', $event))) : 'Evento');
};
$entityLabel = static function (array $item, string $codeField, string $nameField, string $fallbackField) use ($formatValue): string {
    $code = trim((string) ($item[$codeField] ?? ''));
    $name = trim((string) ($item[$nameField] ?? ''));
    if ($code !== '' && $name !== '') { return $code . ' · ' . $name; }
    if ($name !== '') { return $name; }
    if ($code !== '') { return $code; }
    return $formatValue($item[$fallbackField] ?? null);
};
$personLabel = static function (array $item, string $usernameField, string $nameField, string $fallbackField) use ($formatValue): string {
    $username = trim((string) ($item[$usernameField] ?? ''));
    $name = trim((string) ($item[$nameField] ?? ''));
    if ($username !== '' && $name !== '') { return $username . ' / ' . $name; }
    if ($username !== '') { return $username; }
    if ($name !== '') { return $name; }
    return $formatValue($item[$fallbackField] ?? null);
};
$commentAuthor = static function (array $item) use ($formatValue): string {
    foreach (['usuario_username', 'usuario_nombre_completo', 'autor', 'usuario_id'] as $field) {
        $value = trim((string) ($item[$field] ?? ''));
        if ($value !== '') { return $value; }
    }
    return $formatValue(null);
};
$formatDateTime = static function (mixed $value): string {
    $text = trim((string) ($value ?? ''));
    if ($text === '') { return '—'; }
    $timestamp = strtotime($text);
    return $timestamp === false ? $text : date('d/m/Y H:i', $timestamp);
};
$countByState = static function (array $items, string $state): int {
    $count = 0;
    foreach ($items as $item) {
        if (is_array($item) && (string) ($item['estado'] ?? '') === $state) { $count++; }
    }
    return $count;
};
$formatBytes = static function (mixed $bytes): string {
    $size = is_numeric($bytes) ? (int) $bytes : 0;
    if ($size >= 1048576) { return number_format($size / 1048576, 2) . ' MB'; }
    if ($size >= 1024) { return number_format($size / 1024, 1) . ' KB'; }
    return $size . ' bytes';
};
$catalogLabel = static function (array $item, string $descriptionField = 'descripcion'): string {
    $code = trim((string) ($item['codigo'] ?? ''));
    $description = trim((string) ($item[$descriptionField] ?? $item['nombre'] ?? ''));
    if ($code === '') { return $description; }
    if ($description === '') { return $code; }
    return $code . ' - ' . $description;
};
$partCatalogLabel = static function (array $item, string $codeField, string $nameField, string $descriptionField, string $fallbackField) use ($formatValue): string {
    $code = trim((string) ($item[$codeField] ?? ''));
    $description = trim((string) ($item[$descriptionField] ?? ''));
    $name = trim((string) ($item[$nameField] ?? ''));
    $text = $description !== '' ? $description : $name;
    if ($code !== '' && $text !== '') { return $code . ' · ' . $text; }
    if ($code !== '') { return $code; }
    if ($text !== '') { return $text; }
    return $formatValue($item[$fallbackField] ?? null);
};

$totalPartidas = (int) ($ticket['total_partidas'] ?? count($partidas));
$partidasEnRevision = (int) ($ticket['partidas_en_revision'] ?? $countByState($partidas, 'EN_REVISION'));
$partidasAprobadas = (int) ($ticket['partidas_aprobadas'] ?? $countByState($partidas, 'APROBADA'));
$partidasRechazadas = (int) ($ticket['partidas_rechazadas'] ?? $countByState($partidas, 'RECHAZADA'));
$comentariosPorPartida = [];
$comentariosGenerales = [];
$adjuntosPorPartida = [];
$adjuntosGenerales = [];
foreach ($comentarios as $comentario) {
    if (!is_array($comentario)) { continue; }
    $partidaId = (string) ($comentario['partida_id'] ?? '');
    if ($partidaId !== '' && $partidaId !== '0') { $comentariosPorPartida[$partidaId][] = $comentario; } else { $comentariosGenerales[] = $comentario; }
}
foreach ($adjuntos as $adjunto) {
    if (!is_array($adjunto)) { continue; }
    $partidaId = (string) ($adjunto['partida_id'] ?? '');
    if ($partidaId !== '' && $partidaId !== '0') { $adjuntosPorPartida[$partidaId][] = $adjunto; } else { $adjuntosGenerales[] = $adjunto; }
}
?>
<div class="ticket-products ticket-products__page ticket-products__detail">
    <header class="ticket-products__detail-header ticket-products__detail-head">
        <div class="ticket-products__detail-title-row">
            <div class="ticket-products__detail-title">
                <span class="ticket-products__overline">Expediente operativo</span>
                <h1><?= e($ticket['folio'] ?? '') ?></h1>
                <span class="badge ticket-products__badge ticket-products__hero-state ticket-products__badge--<?= e(strtolower($estadoTicket)) ?>" data-status="<?= e($estadoTicket) ?>"><?= e($statusLabel($estadoTicket)) ?></span>
            </div>
            <a class="button button--secondary ticket-products__hero-back" href="/tickets/productos">← Volver al listado</a>
        </div>
        <div class="ticket-products__document-banner" role="note"><span class="ticket-products__document-mark" aria-hidden="true">i</span><span>Este ticket es documental. Autorizar una partida no crea el producto en el catálogo automáticamente.</span></div>
    </header>

    <?php if ($errors !== []): ?>
        <section class="alert alert--danger ticket-products__errors" role="alert" aria-labelledby="ticket-producto-errores"><h2 id="ticket-producto-errores">Revisa la operación</h2><ul><?php foreach ($errors as $field => $message): ?><li><?= e($field) ?>: <?= e($message) ?></li><?php endforeach; ?></ul></section>
    <?php endif; ?>

    <div class="ticket-products__detail-layout home-section">
        <main class="ticket-products__detail-main">
            <section class="ticket-products__detail-card ticket-products__detail-progress" aria-labelledby="ticket-producto-progreso">
                <div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Situación actual</p><h2 id="ticket-producto-progreso">Progreso de resolución</h2></div>
                <dl class="ticket-products__metrics">
                    <div><dt>Estado agregado</dt><dd><?= e($statusLabel($estadoTicket)) ?></dd></div><div><dt>Total de partidas</dt><dd><?= e((string) $totalPartidas) ?></dd></div><div><dt>En revisión</dt><dd><?= e((string) $partidasEnRevision) ?></dd></div><div><dt>Aprobadas</dt><dd><?= e((string) $partidasAprobadas) ?></dd></div><div><dt>Rechazadas</dt><dd><?= e((string) $partidasRechazadas) ?></dd></div>
                </dl>
            </section>

            <section class="ticket-products__detail-partidas" aria-labelledby="ticket-producto-partidas">
                <div class="ticket-products__detail-section-heading"><p class="ticket-products__section-kicker">Revisión documental</p><h2 id="ticket-producto-partidas">Partidas</h2></div>
                <?php if ($partidas === []): ?>
                    <div class="empty-state ticket-products__empty"><strong>Este ticket no tiene partidas visibles.</strong></div>
                <?php else: ?>
                    <datalist id="ticket-producto-unidades-sat-autorizadas"><?php foreach ($approvalSatUnits as $unit): ?><?php if (!is_array($unit)) { continue; } ?><option value="<?= e($catalogLabel($unit, 'nombre')) ?>"></option><?php endforeach; ?></datalist>
                    <datalist id="ticket-producto-claves-sat-autorizadas"><?php foreach ($approvalSatKeys as $satKey): ?><?php if (!is_array($satKey)) { continue; } ?><option value="<?= e($catalogLabel($satKey, 'descripcion')) ?>"></option><?php endforeach; ?></datalist>
                    <div class="ticket-products__lines">
                        <?php foreach ($partidas as $partida): ?>
                            <?php if (!is_array($partida)) { continue; } ?>
                            <?php $partidaId = (string) ($partida['id'] ?? ''); $estadoPartida = (string) ($partida['estado'] ?? ''); $comentariosDePartida = $comentariosPorPartida[$partidaId] ?? []; $adjuntosDePartida = $adjuntosPorPartida[$partidaId] ?? []; $descriptionValue = trim((string) ($partida['descripcion'] ?? '')); ?>
                            <article class="ticket-products__line-card">
                                <header class="ticket-products__line-heading"><div class="ticket-products__line-identity"><span class="ticket-products__line-number"><?= e($partida['numero_partida'] ?? '') ?></span><div><span class="ticket-products__overline">Partida solicitada</span><h3>Partida <?= e($partida['numero_partida'] ?? '') ?></h3><p class="ticket-products__line-summary"><?= e($formatValue($descriptionValue)) ?></p></div></div><div class="ticket-products__chips"><span class="badge ticket-products__badge ticket-products__badge--<?= e(strtolower($estadoPartida)) ?>" data-status="<?= e($estadoPartida) ?>"><?= e($lineStatusLabel($estadoPartida)) ?></span><?php if ($estadoPartida === 'EN_REVISION'): ?><span class="ticket-products__chip">Pendiente de revisión</span><?php endif; ?></div></header>
                                <section class="ticket-products__line-section ticket-products__requested-data" aria-labelledby="ticket-producto-partida-<?= e($partidaId) ?>-datos"><h4 id="ticket-producto-partida-<?= e($partidaId) ?>-datos">Datos solicitados</h4><dl class="ticket-products__line-data"><div class="ticket-products__line-full ticket-products__data-primary"><dt>Descripción solicitada</dt><dd><?= e($formatValue($partida['descripcion'] ?? null)) ?></dd></div><div class="ticket-products__data-primary"><dt>Proveedor documental</dt><dd><?= e($formatValue($partida['proveedor_texto'] ?? null)) ?></dd></div><div class="ticket-products__data-primary"><dt>Clave SAT solicitada</dt><dd><?= e($partCatalogLabel($partida, 'clave_sat_clave', 'clave_sat_descripcion', 'clave_sat_descripcion', 'clave_sat_id')) ?></dd></div><div class="ticket-products__data-primary"><dt>Unidad SAT solicitada</dt><dd><?= e($partCatalogLabel($partida, 'unidad_sat_clave', 'unidad_sat_nombre', 'unidad_sat_descripcion', 'unidad_sat_id')) ?></dd></div><div><dt>Modelo</dt><dd><?= e($formatValue($partida['modelo'] ?? null)) ?></dd></div><div><dt>Marca documental</dt><dd><?= e($formatValue($partida['marca_texto'] ?? null)) ?></dd></div><div><dt>Moneda</dt><dd><?= e($entityLabel($partida, 'moneda_codigo', 'moneda_nombre', 'moneda_id')) ?></dd></div><div><dt>Costo sugerido <span class="ticket-products__muted-inline">solicitado</span></dt><dd><?= e($formatValue($partida['costo_sugerido'] ?? null)) ?></dd></div><div><dt>Peso</dt><dd><?= e($formatValue($partida['peso'] ?? null)) ?></dd></div><div><dt>Lleva serie</dt><dd><?= ((int) ($partida['lleva_serie'] ?? 0)) === 1 ? 'Sí' : 'No' ?></dd></div><div class="ticket-products__line-full"><dt>Observaciones</dt><dd><?= e($formatValue($partida['observaciones'] ?? null)) ?></dd></div></dl></section>
                                <section class="ticket-products__line-section ticket-products__line-response ticket-products__line-response--<?= e(strtolower($estadoPartida)) ?>" aria-labelledby="ticket-producto-partida-<?= e($partidaId) ?>-respuesta"><h4 id="ticket-producto-partida-<?= e($partidaId) ?>-respuesta">Respuesta del área de productos</h4><?php if ($estadoPartida === 'EN_REVISION'): ?><p class="ticket-products__placeholder">Pendiente de resolución.</p><?php else: ?><dl class="ticket-products__line-data"><div><dt>Resuelto por</dt><dd><?= e($personLabel($partida, 'resuelto_por_username', 'resuelto_por_nombre_completo', 'resuelto_por_usuario_id')) ?></dd></div><div><dt>Fecha de resolución</dt><dd><?= e($formatDateTime($partida['resuelto_at'] ?? null)) ?></dd></div><?php if ($estadoPartida === 'APROBADA'): ?><div><dt>Clave autorizada</dt><dd><?= e($formatValue($partida['clave_autorizada'] ?? null)) ?></dd></div><div class="ticket-products__line-full"><dt>Descripción autorizada</dt><dd><?= e($formatValue($partida['descripcion_autorizada'] ?? null)) ?></dd></div><div><dt>Unidad SAT autorizada</dt><dd><?= e($partCatalogLabel($partida, 'unidad_sat_autorizada_clave', 'unidad_sat_autorizada_nombre', 'unidad_sat_autorizada_descripcion', 'unidad_sat_id_autorizada')) ?></dd></div><div><dt>Clave SAT autorizada</dt><dd><?= e($partCatalogLabel($partida, 'clave_sat_autorizada_clave', 'clave_sat_autorizada_descripcion', 'clave_sat_autorizada_descripcion', 'unidad_sat_id_autorizada')) ?></dd></div><?php elseif ($estadoPartida === 'RECHAZADA'): ?><div class="ticket-products__line-full"><dt>Motivo de rechazo</dt><dd><?= e($formatValue($partida['motivo_rechazo'] ?? null)) ?></dd></div><?php endif; ?><div class="ticket-products__line-full"><dt>Comentario / respuesta</dt><dd><?= e($formatValue($partida['comentario_resolucion'] ?? null)) ?></dd></div></dl><?php endif; ?></section>
                                <?php if ($canResolve && !$isCancelled && $estadoPartida === 'EN_REVISION'): ?>
                                    <section class="ticket-products__line-actions" aria-labelledby="ticket-producto-partida-<?= e($partidaId) ?>-acciones"><div class="ticket-products__line-actions-heading"><h4 id="ticket-producto-partida-<?= e($partidaId) ?>-acciones">Resolver partida</h4><p class="ticket-products__hint">Elige una respuesta y completa los datos solicitados.</p></div><div class="ticket-products__resolution-actions"><fieldset class="ticket-products__resolution-chooser"><legend class="ticket-products__visually-hidden">Tipo de resolución</legend><input class="ticket-products__resolution-choice" type="radio" id="resolucion-<?= e($partidaId) ?>-aprobar" name="resolucion-<?= e($partidaId) ?>" value="aprobar" aria-controls="resolucion-<?= e($partidaId) ?>-aprobar-panel"><label class="button" for="resolucion-<?= e($partidaId) ?>-aprobar">Aprobar</label><input class="ticket-products__resolution-choice" type="radio" id="resolucion-<?= e($partidaId) ?>-rechazar" name="resolucion-<?= e($partidaId) ?>" value="rechazar" aria-controls="resolucion-<?= e($partidaId) ?>-rechazar-panel"><label class="button button--secondary ticket-products__resolution-choice-label--danger" for="resolucion-<?= e($partidaId) ?>-rechazar">Rechazar</label></fieldset><div class="ticket-products__resolution-form-area"><div id="resolucion-<?= e($partidaId) ?>-aprobar-panel" class="ticket-products__resolution-form-panel ticket-products__resolution-form-panel--approve"><form class="ticket-products__approval-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/partidas/<?= e($partidaId) ?>/aprobar"><?= csrf_field($csrf) ?><label class="field"><span>Clave autorizada</span><input type="text" name="clave_autorizada" maxlength="16" pattern="[A-Za-z0-9._-]{1,16}" autocomplete="off"></label><label class="field ticket-products__approval-description"><span>Descripción autorizada *</span><input type="text" name="descripcion_autorizada" maxlength="255" value="<?= e($descriptionValue) ?>" required></label><label class="field"><span>Unidad SAT autorizada</span><input type="text" name="unidad_sat_autorizada" list="ticket-producto-unidades-sat-autorizadas" autocomplete="off"></label><label class="field"><span>Clave SAT autorizada</span><input type="text" name="clave_sat_autorizada" list="ticket-producto-claves-sat-autorizadas" autocomplete="off"></label><label class="field ticket-products__field-full"><span>Respuesta / comentario para el solicitante</span><textarea name="comentario_resolucion">Producto autorizado para captura manual en catálogo.</textarea></label><button class="button" type="submit">Aprobar partida</button></form></div><div id="resolucion-<?= e($partidaId) ?>-rechazar-panel" class="ticket-products__resolution-form-panel ticket-products__resolution-form-panel--reject"><form class="ticket-products__action-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/partidas/<?= e($partidaId) ?>/rechazar"><?= csrf_field($csrf) ?><label class="field"><span>Motivo de rechazo *</span><textarea name="motivo_rechazo" required></textarea></label><label class="field"><span>Comentario de resolución</span><textarea name="comentario_resolucion"></textarea></label><button class="button button--secondary ticket-products__danger-action" type="submit">Rechazar partida</button></form></div></div></div></section>
                                <?php elseif ($isCancelled): ?><p class="ticket-products__permission-note">Ticket cancelado; las acciones de la partida están cerradas.</p>
                                <?php elseif ($estadoPartida !== 'APROBADA' && $estadoPartida !== 'RECHAZADA' && !$canResolve): ?><p class="ticket-products__permission-note">No tienes permiso para aprobar o rechazar partidas.</p><?php endif; ?>
                                <section class="ticket-products__line-comments" aria-labelledby="ticket-producto-partida-<?= e($partidaId) ?>-comentarios"><h4 id="ticket-producto-partida-<?= e($partidaId) ?>-comentarios">Comentarios de partida</h4><?php if ($comentariosDePartida === []): ?><p class="ticket-products__hint">Sin comentarios registrados para esta partida.</p><?php else: ?><ul class="ticket-products__comment-list"><?php foreach ($comentariosDePartida as $comentario): ?><li><span class="ticket-products__comment-scope">Partida <?= e($partida['numero_partida'] ?? '') ?></span><p><?= e($formatValue($comentario['comentario'] ?? null)) ?></p><span class="ticket-products__event-meta"><?= e($commentAuthor($comentario)) ?> · <?= e($formatDateTime($comentario['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ul><?php endif; ?><?php if ($canCreateComments && !$isCancelled): ?><form class="ticket-products__action-form ticket-products__comment-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/comentarios"><?= csrf_field($csrf) ?><input type="hidden" name="partida_id" value="<?= e($partidaId) ?>"><label class="field"><span>Agregar comentario a esta partida</span><textarea name="comentario" required></textarea></label><button class="button button--secondary" type="submit">Comentar partida</button></form><?php endif; ?></section>
                                <?php if ($canViewAttachments || $canCreateAttachments): ?><section class="ticket-products__line-attachments" aria-labelledby="ticket-producto-partida-<?= e($partidaId) ?>-adjuntos"><h4 id="ticket-producto-partida-<?= e($partidaId) ?>-adjuntos">Adjuntos de partida</h4><?php if ($canCreateAttachments && !$isCancelled): ?><form class="ticket-products__action-form ticket-products__attachment-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/adjuntos" enctype="multipart/form-data"><?= csrf_field($csrf) ?><input type="hidden" name="partida_id" value="<?= e($partidaId) ?>"><label class="field"><span>Adjuntar soporte a esta partida</span><input type="file" name="adjunto" accept=".pdf,.jpg,.jpeg,.png,.webp,.xml,application/pdf,image/jpeg,image/png,image/webp,application/xml,text/xml" required></label><button class="button button--secondary" type="submit">Subir adjunto de partida</button></form><?php endif; ?><?php if (!$canViewAttachments): ?><p class="ticket-products__hint">No tienes permiso para consultar adjuntos existentes.</p><?php elseif ($adjuntosDePartida === []): ?><p class="ticket-products__hint">Sin adjuntos registrados para esta partida.</p><?php else: ?><ul class="ticket-products__attachment-list"><?php foreach ($adjuntosDePartida as $adjunto): ?><li><strong><?= e($formatValue($adjunto['nombre_original'] ?? null)) ?></strong><a class="button button--sm button--secondary" href="/tickets/productos/<?= e($ticketId) ?>/adjuntos/<?= e((string) ($adjunto['id'] ?? '')) ?>/descargar">Descargar</a><span><?= e(strtoupper($formatValue($adjunto['extension'] ?? null))) ?> · <?= e($formatValue($adjunto['mime'] ?? null)) ?> · <?= e($formatBytes($adjunto['tamano_bytes'] ?? null)) ?></span><span class="ticket-products__event-meta"><?= e($commentAuthor(['usuario_id' => $adjunto['subido_por_usuario_id'] ?? null])) ?> · <?= e($formatDateTime($adjunto['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </main>

        <aside class="ticket-products__detail-aside">
            <section class="ticket-products__detail-card ticket-products__detail-context" aria-labelledby="ticket-producto-resumen"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Contexto</p><h2 id="ticket-producto-resumen">Resumen</h2></div><dl class="ticket-products__summary"><div><dt>Empresa</dt><dd><?= e($entityLabel($ticket, 'empresa_codigo', 'empresa_nombre', 'empresa_id')) ?></dd></div><div><dt>Almacén</dt><dd><?= e($entityLabel($ticket, 'almacen_codigo', 'almacen_nombre', 'almacen_id')) ?></dd></div><div><dt>Solicitante</dt><dd><?= e($personLabel($ticket, 'solicitante_username', 'solicitante_nombre_completo', 'solicitante_usuario_id')) ?></dd></div><div class="ticket-products__summary-dates"><div><dt>Creación</dt><dd><?= e($formatDateTime($ticket['created_at'] ?? null)) ?></dd></div><div><dt>Actualización</dt><dd><?= e($formatDateTime($ticket['updated_at'] ?? null)) ?></dd></div></div><?php if (($ticket['motivo_cancelacion'] ?? null) !== null): ?><div><dt>Motivo de cancelación</dt><dd><?= e($formatValue($ticket['motivo_cancelacion'])) ?></dd></div><?php endif; ?><div class="ticket-products__summary-full"><dt>Observaciones generales</dt><dd><?= e($formatValue($ticket['observaciones_generales'] ?? null)) ?></dd></div></dl></section>
            <?php if ($canViewAttachments || $canCreateAttachments): ?><section class="ticket-products__detail-card ticket-products__detail-attachments" aria-labelledby="ticket-producto-adjuntos"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Documentos</p><h2 id="ticket-producto-adjuntos">Adjuntos generales</h2></div><p class="ticket-products__hint">Soporte privado para revisar la solicitud.</p><?php if ($canCreateAttachments && !$isCancelled): ?><form class="ticket-products__action-form ticket-products__attachment-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/adjuntos" enctype="multipart/form-data"><?= csrf_field($csrf) ?><label class="field"><span>Adjuntar soporte</span><input type="file" name="adjunto" accept=".pdf,.jpg,.jpeg,.png,.webp,.xml,application/pdf,image/jpeg,image/png,image/webp,application/xml,text/xml" required></label><p class="ticket-products__hint">Formatos: PDF, JPG, JPEG, PNG, WEBP o XML. Máximo 5 MB.</p><button class="button" type="submit">Subir adjunto</button></form><?php endif; ?><?php if (!$canViewAttachments): ?><p class="ticket-products__placeholder">No tienes permiso para consultar adjuntos existentes.</p><?php elseif ($adjuntosGenerales === []): ?><p class="ticket-products__placeholder">Sin adjuntos generales registrados.</p><?php else: ?><ul class="ticket-products__attachment-list"><?php foreach ($adjuntosGenerales as $adjunto): ?><li><strong><?= e($formatValue($adjunto['nombre_original'] ?? null)) ?></strong><a class="button button--sm button--secondary" href="/tickets/productos/<?= e($ticketId) ?>/adjuntos/<?= e((string) ($adjunto['id'] ?? '')) ?>/descargar">Descargar</a><span><?= e(strtoupper($formatValue($adjunto['extension'] ?? null))) ?> · <?= e($formatValue($adjunto['mime'] ?? null)) ?> · <?= e($formatBytes($adjunto['tamano_bytes'] ?? null)) ?></span><span class="ticket-products__event-meta"><?= e($commentAuthor(['usuario_id' => $adjunto['subido_por_usuario_id'] ?? null])) ?> · <?= e($formatDateTime($adjunto['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>
            <section class="ticket-products__detail-card ticket-products__detail-comments" aria-labelledby="ticket-producto-comentarios"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Bitácora documental</p><h2 id="ticket-producto-comentarios">Comentarios generales</h2></div><p class="ticket-products__hint">Los comentarios documentan la solicitud y no modifican su estado.</p><?php if ($comentariosGenerales === []): ?><p class="ticket-products__placeholder">Sin comentarios generales registrados.</p><?php else: ?><ul class="ticket-products__comment-list"><?php foreach ($comentariosGenerales as $comentario): ?><li><span class="ticket-products__comment-scope">Comentario general</span><p><?= e($formatValue($comentario['comentario'] ?? null)) ?></p><span class="ticket-products__event-meta"><?= e($commentAuthor($comentario)) ?> · <?= e($formatDateTime($comentario['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ul><?php endif; ?><?php if ($canCreateComments && !$isCancelled): ?><form class="ticket-products__action-form ticket-products__comment-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/comentarios"><?= csrf_field($csrf) ?><label class="field"><span>Agregar comentario general</span><textarea name="comentario" required></textarea></label><button class="button" type="submit">Agregar comentario</button></form><?php endif; ?></section>
            <?php if ($canViewEvents): ?><section class="ticket-products__detail-card ticket-products__detail-events" aria-labelledby="ticket-producto-eventos" aria-label="Eventos"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Trazabilidad</p><h2 id="ticket-producto-eventos">Actividad</h2></div><?php if ($eventos === []): ?><p class="ticket-products__hint">Sin eventos visibles.</p><?php else: ?><ol class="ticket-products__events"><?php foreach ($eventos as $evento): ?><?php if (!is_array($evento)) { continue; } ?><li data-event="<?= e((string) ($evento['evento'] ?? '')) ?>"><span class="ticket-products__event-type"><?= e($eventLabel((string) ($evento['evento'] ?? ''))) ?></span><span class="ticket-products__event-copy"><?= e($formatValue($evento['descripcion'] ?? null)) ?></span><span class="ticket-products__event-meta"><?= e($commentAuthor(['usuario_id' => $evento['usuario_id'] ?? null])) ?> · <?= e($formatDateTime($evento['created_at'] ?? null)) ?></span></li><?php endforeach; ?></ol><?php endif; ?></section><?php endif; ?>
            <section class="ticket-products__detail-card ticket-products__detail-mail" aria-labelledby="ticket-producto-correo"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Notificaciones</p><h2 id="ticket-producto-correo">Correo electrónico</h2></div><p class="ticket-products__hint">Las notificaciones se gestionan mediante la cola administrativa de correo.</p><?php if ($canResendEmail): ?><p class="ticket-products__permission-note">El reenvío manual no está disponible.</p><?php endif; ?></section>
            <?php if ($isCancelled): ?><section class="ticket-products__detail-card ticket-products__detail-cancel ticket-products__detail-cancel--closed" aria-labelledby="ticket-producto-cancelar"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Acción administrativa</p><h2 id="ticket-producto-cancelar">Ticket cancelado</h2></div><p class="ticket-products__hint">Este expediente está cerrado y no admite nuevas acciones.</p><?php if (($ticket['motivo_cancelacion'] ?? null) !== null): ?><p><strong>Motivo:</strong> <?= e($formatValue($ticket['motivo_cancelacion'])) ?></p><?php endif; ?></section><?php elseif ($canCancel): ?><section class="ticket-products__detail-card ticket-products__detail-cancel" aria-labelledby="ticket-producto-cancelar"><div class="ticket-products__detail-card-heading"><p class="ticket-products__section-kicker">Acción administrativa</p><h2 id="ticket-producto-cancelar">Cancelar ticket</h2></div><p class="ticket-products__hint">La cancelación es terminal y cierra las acciones pendientes.</p><form class="ticket-products__action-form ticket-products__cancel-form" method="post" action="/tickets/productos/<?= e($ticketId) ?>/cancelar"><?= csrf_field($csrf) ?><label class="field"><span>Motivo de cancelación *</span><textarea name="motivo" required></textarea></label><button class="button button--secondary ticket-products__danger-action" type="submit">Cancelar ticket</button></form></section><?php endif; ?>
        </aside>
    </div>
</div>
