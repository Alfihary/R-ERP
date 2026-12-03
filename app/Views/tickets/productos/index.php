<?php

declare(strict_types=1);

if (!is_array($tickets ?? null)) {
    throw new RuntimeException('Product ticket index data is incomplete.');
}

$permissions = is_array($permissions ?? null) ? $permissions : [];
$canView = ($permissions['canView'] ?? false) === true;
$canCreate = ($permissions['canCreate'] ?? false) === true;
$listing = is_array($listing ?? null) ? $listing : [
    'items' => $tickets,
    'pagination' => [
        'page' => 1,
        'perPage' => 20,
        'total' => count($tickets),
        'totalPages' => 1,
    ],
    'filters' => [
        'folio' => '',
        'estado' => '',
        'empresa_id' => null,
        'almacen_id' => null,
        'fecha_desde' => '',
        'fecha_hasta' => '',
    ],
];
$filters = is_array($listing['filters'] ?? null) ? $listing['filters'] : [];
$pagination = is_array($listing['pagination'] ?? null) ? $listing['pagination'] : [];
$page = (int) ($pagination['page'] ?? 1);
$perPage = (int) ($pagination['perPage'] ?? 20);
$total = (int) ($pagination['total'] ?? count($tickets));
$totalPages = (int) ($pagination['totalPages'] ?? 1);
$states = [
    '' => 'Todos',
    'EN_REVISION' => 'En revisión',
    'RESUELTO_PARCIAL' => 'Resuelto parcialmente',
    'APROBADO' => 'Aprobado',
    'RECHAZADO' => 'Rechazado',
    'CANCELADO' => 'Cancelado',
];
$statusSummaryCounts = [
    'EN_REVISION' => 0,
    'RESUELTO_PARCIAL' => 0,
    'APROBADO' => 0,
    'RECHAZADO' => 0,
    'CANCELADO' => 0,
];

foreach ($tickets as $ticket) {
    if (!is_array($ticket)) {
        continue;
    }

    $status = (string) ($ticket['estado'] ?? '');

    if (array_key_exists($status, $statusSummaryCounts)) {
        $statusSummaryCounts[$status]++;
    }
}
$statusLabel = static function (string $status) use ($states): string {
    return $states[$status] ?? ($status !== '' ? ucwords(strtolower(str_replace('_', ' ', $status))) : 'Sin estado');
};
$hasActiveFilters = false;
foreach (['folio', 'estado', 'empresa_id', 'almacen_id', 'fecha_desde', 'fecha_hasta'] as $filterKey) {
    if (($filters[$filterKey] ?? '') !== null && trim((string) ($filters[$filterKey] ?? '')) !== '') {
        $hasActiveFilters = true;
        break;
    }
}
$entityMark = static function (mixed $value): string {
    $label = trim((string) $value);

    if ($label === '') {
        return '—';
    }

    preg_match('/^(.{1})/u', $label, $matches);

    return strtoupper($matches[1] ?? substr($label, 0, 1));
};
$pageUrl = static function (int $targetPage) use ($filters, $perPage): string {
    $query = [];

    foreach (['folio', 'estado', 'empresa_id', 'almacen_id', 'fecha_desde', 'fecha_hasta'] as $field) {
        $value = $filters[$field] ?? '';

        if ($value !== null && trim((string) $value) !== '') {
            $query[$field] = (string) $value;
        }
    }

    $query['page'] = max(1, $targetPage);
    $query['per_page'] = $perPage;

    return '/tickets/productos?' . http_build_query($query);
};
$ticketRows = [];
foreach ($tickets as $ticket) {
    if (!is_array($ticket)) {
        continue;
    }

    $estado = (string) ($ticket['estado'] ?? '');
    $createdAt = trim((string) ($ticket['created_at'] ?? ''));
    $createdDate = '—';
    $createdDatePart = substr($createdAt, 0, 10);
    $totalPartidas = (int) ($ticket['total_partidas'] ?? 0);
    $partidaWord = $totalPartidas === 1 ? 'partida' : 'partidas';
    $progressLabel = sprintf(
        '%d %s: %d pendientes, %d aprobadas, %d rechazadas',
        $totalPartidas,
        $partidaWord,
        (int) ($ticket['partidas_en_revision'] ?? 0),
        (int) ($ticket['partidas_aprobadas'] ?? 0),
        (int) ($ticket['partidas_rechazadas'] ?? 0)
    );

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $createdDatePart) === 1) {
        [$year, $month, $day] = array_map('intval', explode('-', $createdDatePart));

        if (checkdate($month, $day, $year)) {
            $createdDate = sprintf('%02d/%02d/%04d', $day, $month, $year);
        }
    }

    $ticketRows[] = [
        'ticket' => $ticket,
        'status' => $estado,
        'status_label' => $statusLabel($estado),
        'created_date' => $createdDate,
        'total_partidas' => $totalPartidas,
        'partida_word' => $partidaWord,
        'progress_label' => $progressLabel,
    ];
}
?>
<div class="ticket-products ticket-products__page ticket-products__index">
        <header class="page-heading ticket-products__hero ticket-products__index-hero">
            <div class="ticket-products__index-header-content">
                <div class="ticket-products__index-eyebrow">
                    <p class="page-heading__path">Bandeja de trabajo</p>
                    <span class="ticket-products__header-chip">Flujo documental</span>
                </div>
                <h1>Tickets de producto</h1>
                <p>Solicitudes de alta, revisión y resolución de productos.</p>
            </div>
            <div class="ticket-products__index-header-action">
                <?php if ($canCreate): ?>
                    <a class="button" href="/tickets/productos/crear">Nuevo ticket</a>
                <?php else: ?>
                    <span class="ticket-products__permission-note">No tienes permiso para crear tickets.</span>
                <?php endif; ?>
            </div>
        </header>

        <section class="home-section ticket-products__section ticket-products__index-panel" aria-labelledby="tickets-productos-filtros">
            <div class="home-section__heading ticket-products__filter-card-header">
                <div>
                    <p class="section-kicker">Consulta</p>
                    <h2 id="tickets-productos-filtros">Filtros de búsqueda</h2>
                </div>
                <div class="ticket-products__filter-summary ticket-products__status-summary" aria-label="Resumen de estados de la página actual">
                    <span class="ticket-products__summary-chip ticket-products__summary-chip--total">Total <?= e((string) $total) ?></span>
                    <?php foreach (['EN_REVISION', 'RESUELTO_PARCIAL', 'APROBADO', 'RECHAZADO', 'CANCELADO'] as $summaryStatus): ?>
                        <span class="ticket-products__summary-chip ticket-products__summary-chip--<?= e(strtolower($summaryStatus)) ?>">
                            <?= e($statusLabel($summaryStatus)) ?> <?= e((string) $statusSummaryCounts[$summaryStatus]) ?>
                        </span>
                    <?php endforeach; ?>
                    <small class="ticket-products__summary-scope">Total corresponde a los resultados filtrados; los estados corresponden a la página actual.</small>
                </div>
            </div>

            <form class="ticket-products__filters" method="get" action="/tickets/productos">
                <label class="field" for="ticket-producto-folio">
                    <span>Folio</span>
                    <input id="ticket-producto-folio" name="folio" value="<?= e($filters['folio'] ?? '') ?>">
                </label>

                <label class="field" for="ticket-producto-estado">
                    <span>Estado</span>
                    <select id="ticket-producto-estado" name="estado">
                        <?php foreach ($states as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= (string) ($filters['estado'] ?? '') === $value ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="field" for="ticket-producto-empresa">
                    <span>Empresa</span>
                    <small class="ticket-products__help">Empresa asignada al ticket.</small>
                    <input id="ticket-producto-empresa" name="empresa_id" inputmode="numeric" value="<?= e($filters['empresa_id'] ?? '') ?>">
                </label>

                <label class="field" for="ticket-producto-almacen">
                    <span>Almacén</span>
                    <small class="ticket-products__help">Almacén asignado al ticket.</small>
                    <input id="ticket-producto-almacen" name="almacen_id" inputmode="numeric" value="<?= e($filters['almacen_id'] ?? '') ?>">
                </label>

                <label class="field" for="ticket-producto-fecha-desde">
                    <span>Desde</span>
                    <input id="ticket-producto-fecha-desde" name="fecha_desde" type="date" value="<?= e($filters['fecha_desde'] ?? '') ?>">
                </label>

                <label class="field" for="ticket-producto-fecha-hasta">
                    <span>Hasta</span>
                    <input id="ticket-producto-fecha-hasta" name="fecha_hasta" type="date" value="<?= e($filters['fecha_hasta'] ?? '') ?>">
                </label>

                <label class="field" for="ticket-producto-per-page">
                    <span>Por página</span>
                    <select id="ticket-producto-per-page" name="per_page">
                        <?php foreach ([10, 20, 50] as $option): ?>
                            <option value="<?= e((string) $option) ?>" <?= $perPage === $option ? 'selected' : '' ?>>
                                <?= e((string) $option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div class="ticket-products__filter-actions">
                    <button class="button" type="submit">Aplicar</button>
                    <a class="button button--secondary" href="/tickets/productos">Limpiar filtros</a>
                </div>
            </form>
        </section>

        <section class="home-section ticket-products__section ticket-products__index-panel" aria-labelledby="tickets-productos-listado">
            <div class="home-section__heading ticket-products__index-result-header">
                <div>
                    <p class="section-kicker">Bandeja documental</p>
                    <h2 id="tickets-productos-listado">Listado</h2>
                </div>
                <p class="ticket-products__result-summary">
                    <?= e((string) $total) ?> resultado<?= $total === 1 ? '' : 's' ?> ·
                    página <?= e((string) $page) ?> de <?= e((string) $totalPages) ?>
                </p>
            </div>

            <?php if ($tickets === []): ?>
                <div class="empty-state ticket-products__empty">
                    <?php if ($hasActiveFilters): ?>
                        <strong>No hay resultados con estos filtros.</strong>
                        <p>Prueba con otros criterios o limpia los filtros para consultar toda la bandeja.</p>
                        <a class="button button--secondary" href="/tickets/productos">Limpiar filtros</a>
                    <?php else: ?>
                        <strong>No existen tickets todavía.</strong>
                        <p>Registra una solicitud documental para verla en esta bandeja.</p>
                        <?php if ($canCreate): ?>
                            <a class="button" href="/tickets/productos/crear">Nuevo ticket</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="table-scroll ticket-products__table-wrap ticket-products__desktop-table">
                    <p class="ticket-products__table-hint" id="tickets-productos-table-hint" role="note">
                        Desliza horizontalmente para consultar todas las columnas.
                    </p>
                    <table class="data-table ticket-products__table" aria-describedby="tickets-productos-table-hint">
                        <caption>Tickets documentales de solicitud de alta de productos</caption>
                        <thead>
                            <tr>
                                <th scope="col">Folio</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Empresa / almacén</th>
                                <th scope="col">Solicitante</th>
                                <th scope="col">Fecha</th>
                                <th scope="col">Progreso de partidas</th>
                                <th scope="col">Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ticketRows as $row): ?>
                                <?php
                                $ticket = $row['ticket'];
                                $estado = $row['status'];
                                $createdDate = $row['created_date'];
                                $totalPartidas = $row['total_partidas'];
                                $partidaWord = $row['partida_word'];
                                $progressLabel = $row['progress_label'];
                                ?>
                                <tr>
                                    <td data-label="Folio"><strong><?= e($ticket['folio'] ?? '') ?></strong></td>
                                    <td data-label="Estado"><span class="badge ticket-products__badge ticket-products__badge--<?= e(strtolower($estado)) ?>"><?= e($row['status_label']) ?></span></td>
                                    <td data-label="Empresa / almacén">
                                        <div class="ticket-products__entity">
                                            <span class="ticket-products__entity-mark" aria-hidden="true"><?= e($entityMark($ticket['empresa_nombre'] ?? '')) ?></span>
                                            <span>
                                                <strong><?= e($ticket['empresa_nombre'] ?? '—') ?></strong>
                                                <?php if (trim((string) ($ticket['empresa_nombre'] ?? '')) === ''): ?>
                                                    <span class="ticket-products__muted">ID <?= e($ticket['empresa_id'] ?? '—') ?></span>
                                                <?php endif; ?>
                                                <span class="ticket-products__entity-secondary">
                                                    <?= e($ticket['almacen_nombre'] ?? ('Almacén ' . ($ticket['almacen_id'] ?? '—'))) ?><?php if (trim((string) ($ticket['almacen_codigo'] ?? '')) !== ''): ?> · <?= e($ticket['almacen_codigo']) ?><?php endif; ?>
                                                </span>
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Solicitante">
                                        <div class="ticket-products__entity">
                                            <span>
                                                <strong><?= e($ticket['solicitante_nombre'] ?? '—') ?></strong>
                                                <?php if (trim((string) ($ticket['solicitante_nombre'] ?? '')) === ''): ?>
                                                    <span class="ticket-products__muted">ID <?= e($ticket['solicitante_id'] ?? '—') ?></span>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Fecha"><?= e($createdDate) ?></td>
                                    <td data-label="Progreso de partidas" aria-label="<?= e($progressLabel) ?>" title="<?= e($progressLabel) ?>">
                                        <div class="ticket-products__progress">
                                            <span class="ticket-products__progress-line">
                                                <?= e((string) $totalPartidas) ?> <?= e($partidaWord) ?> ·
                                                <?= e($ticket['partidas_en_revision'] ?? '0') ?> pend. ·
                                                <?= e($ticket['partidas_aprobadas'] ?? '0') ?> apr. ·
                                                <?= e($ticket['partidas_rechazadas'] ?? '0') ?> rech.
                                            </span>
                                        </div>
                                    </td>
                                    <td data-label="Detalle">
                                        <?php if ($canView): ?>
                                            <a class="button button--sm button--secondary ticket-products__detail-link" href="/tickets/productos/folio/<?= e(rawurlencode((string) ($ticket['folio'] ?? ''))) ?>">
                                                Ver detalle
                                            </a>
                                        <?php else: ?>
                                            <span class="ticket-products__permission-note">Sin permiso de detalle</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="ticket-products__mobile-list" aria-label="Tickets de producto">
                    <?php foreach ($ticketRows as $row): ?>
                        <?php
                        $ticket = $row['ticket'];
                        $companyName = trim((string) ($ticket['empresa_nombre'] ?? ''));
                        $warehouseName = trim((string) ($ticket['almacen_nombre'] ?? ''));
                        $warehouseCode = trim((string) ($ticket['almacen_codigo'] ?? ''));
                        $requesterName = trim((string) ($ticket['solicitante_nombre'] ?? ''));
                        ?>
                        <article class="ticket-products__mobile-card">
                            <header class="ticket-products__mobile-card-header">
                                <a class="ticket-products__mobile-folio" href="/tickets/productos/folio/<?= e(rawurlencode((string) ($ticket['folio'] ?? ''))) ?>">
                                    <?= e($ticket['folio'] ?? '') ?>
                                </a>
                                <span class="badge ticket-products__badge ticket-products__mobile-status ticket-products__badge--<?= e(strtolower($row['status'])) ?>">
                                    <?= e($row['status_label']) ?>
                                </span>
                            </header>

                            <div class="ticket-products__mobile-organization">
                                <strong><?= e($companyName !== '' ? $companyName : 'Empresa ' . ($ticket['empresa_id'] ?? '—')) ?></strong>
                                <span class="ticket-products__mobile-warehouse">
                                    <?= e($warehouseName !== '' ? $warehouseName : 'Almacén ' . ($ticket['almacen_id'] ?? '—')) ?><?php if ($warehouseCode !== ''): ?> · <?= e($warehouseCode) ?><?php endif; ?>
                                </span>
                            </div>

                            <dl class="ticket-products__mobile-meta">
                                <div>
                                    <dt>Solicitante</dt>
                                    <dd><?= e($requesterName !== '' ? $requesterName : 'Usuario ' . ($ticket['solicitante_id'] ?? '—')) ?></dd>
                                </div>
                                <div>
                                    <dt>Fecha</dt>
                                    <dd><?= e($row['created_date']) ?></dd>
                                </div>
                            </dl>

                            <div class="ticket-products__mobile-progress" aria-label="<?= e($row['progress_label']) ?>" title="<?= e($row['progress_label']) ?>">
                                <strong><?= e((string) $row['total_partidas']) ?> <?= e($row['partida_word']) ?></strong>
                                <span><?= e($ticket['partidas_en_revision'] ?? '0') ?> pend. · <?= e($ticket['partidas_aprobadas'] ?? '0') ?> apr. · <?= e($ticket['partidas_rechazadas'] ?? '0') ?> rech.</span>
                            </div>

                            <?php if ($canView): ?>
                                <a class="button button--sm button--secondary ticket-products__mobile-detail" href="/tickets/productos/folio/<?= e(rawurlencode((string) ($ticket['folio'] ?? ''))) ?>">
                                    Ver detalle
                                </a>
                            <?php else: ?>
                                <span class="ticket-products__permission-note">Sin permiso de detalle</span>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>

                <nav class="ticket-products__pagination" aria-label="Paginación de tickets de productos">
                    <?php if ($page > 1): ?>
                        <a class="button button--secondary" href="<?= e($pageUrl($page - 1)) ?>">Anterior</a>
                    <?php else: ?>
                        <span class="button button--secondary ticket-products__disabled-action" aria-disabled="true">Anterior</span>
                    <?php endif; ?>

                    <span class="ticket-products__page-indicator">
                        Página <?= e((string) $page) ?> de <?= e((string) $totalPages) ?>
                    </span>

                    <?php if ($page < $totalPages): ?>
                        <a class="button button--secondary" href="<?= e($pageUrl($page + 1)) ?>">Siguiente</a>
                    <?php else: ?>
                        <span class="button button--secondary ticket-products__disabled-action" aria-disabled="true">Siguiente</span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
    </div>
