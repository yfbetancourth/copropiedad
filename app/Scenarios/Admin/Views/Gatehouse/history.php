<?php

declare(strict_types=1);

use App\Modules\Gatehouse\GatehouseHistory;
use App\Modules\Gatehouse\GatehouseService;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$plate = static fn (string $value): string => '<span class="gatehouse-plate">' . $escape($value) . '</span>';
$section = 'history';
$type = $filters['tipo'];
$statuses = GatehouseHistory::STATUS_LABELS[$type];
$historyPath = $basePath . '/porteria/historial';
$link = static fn (array $overrides = [], string $path = ''): string => $escape(
    $historyPath . $path . '?' . http_build_query(array_merge($filters, $overrides))
);
$today = new DateTimeImmutable('today');
$ranges = [
    'Hoy' => [$today, $today],
    '7 días' => [$today->modify('-6 days'), $today],
    '30 días' => [$today->modify('-29 days'), $today],
    'Este mes' => [$today->modify('first day of this month'), $today],
    'Todo' => [null, null],
];
$columns = [
    'visitantes' => ['Visitante', 'Inmueble', 'Llegada', 'Salida', 'Permanencia', 'Vehículo', 'Registró'],
    'paquetes' => ['Paquete', 'Inmueble', 'Recibido', 'Entregado', 'En portería', 'Recibió', 'Registró'],
    'parqueaderos' => ['Placa', 'Parqueadero', 'Entrada', 'Salida', 'Permanencia', 'Vehículo de', 'Registró'],
][$type];
$searchHint = [
    'visitantes' => 'Nombre, documento, placa o inmueble',
    'paquetes' => 'Inmueble, paquete o transportadora',
    'parqueaderos' => 'Placa, parqueadero o inmueble',
][$type];
$filtered = $filters['q'] !== '' || $filters['estado'] !== 'todos' || $filters['desde'] !== '' || $filters['hasta'] !== '';
['total' => $total, 'page' => $page, 'pages' => $pages] = $result;
?>
<section class="content">
    <?php require __DIR__ . '/partials/header.php'; ?>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <nav class="me-auto" aria-label="Tipo de registro">
            <ul class="nav nav-pills flex-wrap gap-1">
                <?php foreach (GatehouseHistory::TYPE_LABELS as $typeKey => $typeLabel): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $typeKey === $type ? ' active' : '' ?>"<?= $typeKey === $type ? ' aria-current="page"' : '' ?>
                           href="<?= $link(['tipo' => $typeKey, 'estado' => 'todos']) ?>"><?= $escape($typeLabel) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php if ($total > 0): ?>
            <a class="btn btn-outline-primary btn-sm" href="<?= $link([], '/exportar') ?>"><i class="bi bi-filetype-csv me-1" aria-hidden="true"></i>Exportar CSV</a>
        <?php endif; ?>
    </div>

    <form class="card card-body mb-3" method="get" action="<?= $escape($historyPath) ?>" role="search">
        <input type="hidden" name="tipo" value="<?= $escape($type) ?>">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-lg-2">
                <label class="form-label small mb-1" for="history-from">Desde</label>
                <input class="form-control" type="date" id="history-from" name="desde" value="<?= $escape($filters['desde']) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label small mb-1" for="history-to">Hasta</label>
                <input class="form-control" type="date" id="history-to" name="hasta" value="<?= $escape($filters['hasta']) ?>">
            </div>
            <div class="col-sm-5 col-lg-3">
                <label class="form-label small mb-1" for="history-status">Estado</label>
                <select class="form-select" id="history-status" name="estado">
                    <option value="todos">Todos</option>
                    <?php foreach ($statuses as $statusKey => $statusLabel): ?>
                        <option value="<?= $escape($statusKey) ?>"<?= $filters['estado'] === $statusKey ? ' selected' : '' ?>><?= $escape($statusLabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-7 col-lg-3">
                <label class="form-label small mb-1" for="history-search">Buscar</label>
                <input class="form-control" type="search" id="history-search" name="q" maxlength="100" value="<?= $escape($filters['q']) ?>" placeholder="<?= $escape($searchHint) ?>">
            </div>
            <div class="col-lg-2 d-grid">
                <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Consultar</button>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-1 mt-2">
            <?php foreach ($ranges as $rangeLabel => [$rangeFrom, $rangeTo]): ?>
                <?php
                $range = ['desde' => $rangeFrom?->format('Y-m-d') ?? '', 'hasta' => $rangeTo?->format('Y-m-d') ?? ''];
                $isRange = $filters['desde'] === $range['desde'] && $filters['hasta'] === $range['hasta'];
                ?>
                <a class="btn btn-sm <?= $isRange ? 'btn-secondary' : 'btn-outline-secondary' ?>"<?= $isRange ? ' aria-current="true"' : '' ?> href="<?= $link($range) ?>"><?= $escape($rangeLabel) ?></a>
            <?php endforeach; ?>
        </div>
    </form>

    <?php if ($total === 0): ?>
        <div class="alert alert-light border"><?= $filtered
            ? 'No hay registros que cumplan los filtros. Amplía las fechas con «Todo» o borra la búsqueda.'
            : 'Aún no hay registros.' ?></div>
    <?php else: ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title h6 mb-0" id="history-title">Histórico de <?= $escape(mb_strtolower(GatehouseHistory::TYPE_LABELS[$type], 'UTF-8')) ?> · <?= $total ?> <?= $total === 1 ? 'registro' : 'registros' ?></h2>
            </div>
            <div class="gatehouse-history" tabindex="0" role="region" aria-labelledby="history-title">
                <table class="table table-sm table-striped align-middle mb-0" aria-labelledby="history-title">
                    <thead><tr><?php foreach ($columns as $column): ?><th scope="col"><?= $escape($column) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($result['rows'] as $row): ?>
                            <?php
                            $isOpen = $row['ended_at'] === null;
                            $openedBy = (string) ($row['opened_by_name'] ?? '');
                            $closedBy = (string) ($row['closed_by_name'] ?? '');
                            // Primera celda: el dato principal y, debajo, sus detalles.
                            [$main, $details] = match ($type) {
                                'paquetes' => [$escape((string) $row['description']), [$row['carrier']]],
                                'parqueaderos' => [$plate((string) $row['vehicle_plate']), []],
                                default => [$escape((string) $row['visitor_name']), [$row['document_number'], $row['notes']]],
                            };
                            [$extra, $extraDetails] = match ($type) {
                                'paquetes' => [$row['delivered_to'] === null ? '—' : $escape((string) $row['delivered_to']), []],
                                'parqueaderos' => [$escape(GatehouseService::KIND_LABELS[$row['kind']] ?? (string) $row['kind']), [$row['visitor_name'], $row['unit_name']]],
                                default => [$row['vehicle_plate'] === null ? '—' : $plate((string) $row['vehicle_plate']), [$row['spot_name']]],
                            };
                            $notEmpty = static fn (?string $value): bool => $value !== null && $value !== '';
                            $extraText = implode(' · ', array_filter($extraDetails, $notEmpty));
                            ?>
                            <tr>
                                <th scope="row" class="fw-normal">
                                    <span class="fw-semibold"><?= $main ?></span>
                                    <?php foreach (array_filter($details, $notEmpty) as $detail): ?>
                                        <span class="d-block small text-secondary"><?= $escape((string) $detail) ?></span>
                                    <?php endforeach; ?>
                                </th>
                                <td data-label="<?= $escape($columns[1]) ?>"><?= $escape((string) ($type === 'parqueaderos' ? $row['spot_name'] : $row['unit_name'])) ?></td>
                                <td data-label="<?= $escape($columns[2]) ?>" class="text-nowrap"><?= $escape(GatehouseHistory::dateTime($row['started_at'])) ?></td>
                                <td data-label="<?= $escape($columns[3]) ?>" class="text-nowrap">
                                    <?= $isOpen
                                        ? '<span class="badge text-bg-warning">' . $escape($statuses['abiertos']) . '</span>'
                                        : $escape(GatehouseHistory::dateTime($row['ended_at'])) ?>
                                </td>
                                <td data-label="<?= $escape($columns[4]) ?>" class="text-nowrap"><?= $escape(GatehouseHistory::duration((string) $row['started_at'], $row['ended_at'])) ?></td>
                                <td data-label="<?= $escape($columns[5]) ?>">
                                    <?= $extra ?>
                                    <?php if ($extraText !== ''): ?><span class="small text-secondary"><?= $escape($extraText) ?></span><?php endif; ?>
                                </td>
                                <td data-label="<?= $escape($columns[6]) ?>" class="small">
                                    <?= $openedBy !== '' ? $escape($openedBy) : '—' ?>
                                    <?php if ($closedBy !== '' && $closedBy !== $openedBy): ?>
                                        <span class="text-secondary">· <?= $type === 'paquetes' ? 'entrega' : 'salida' ?>: <?= $escape($closedBy) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1): ?>
                <nav class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2" aria-label="Páginas del histórico">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-sm btn-outline-secondary" rel="prev" href="<?= $link(['pagina' => $page - 1]) ?>"><i class="bi bi-chevron-left me-1" aria-hidden="true"></i>Más recientes</a>
                    <?php endif; ?>
                    <span class="small text-secondary">Página <?= $page ?> de <?= $pages ?></span>
                    <?php if ($page < $pages): ?>
                        <a class="btn btn-sm btn-outline-secondary" rel="next" href="<?= $link(['pagina' => $page + 1]) ?>">Más antiguos<i class="bi bi-chevron-right ms-1" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
