<?php

declare(strict_types=1);

/**
 * Encabezado de Portería: título, resumen en vivo (visitantes dentro, paquetes por entregar, parqueaderos libres),
 * pestañas de las secciones y el mensaje de la última acción.
 * Variables: $section ('visitors' | 'packages' | 'parking' | 'history'), $stats, $flash, $basePath, $escape.
 */
$tabs = [
    'visitors' => ['/porteria', 'bi-person-walking', 'Visitantes'],
    'packages' => ['/porteria/paquetes', 'bi-box-seam', 'Paquetes'],
    'parking' => ['/porteria/parqueaderos', 'bi-p-square', 'Parqueaderos'],
    'history' => ['/porteria/historial', 'bi-clock-history', 'Histórico'],
];
$parkingTotal = (int) $stats['parkingTotal'];
$parkingFree = (int) $stats['parkingFree'];
$kpis = [
    ['visitors', 'bi-person-walking', (string) (int) $stats['inside'], (int) $stats['inside'] === 1 ? 'visitante dentro' : 'visitantes dentro', 'text-primary'],
    ['packages', 'bi-box-seam', (string) (int) $stats['packages'], (int) $stats['packages'] === 1 ? 'paquete por entregar' : 'paquetes por entregar', (int) $stats['packages'] > 0 ? 'text-warning-emphasis' : 'text-secondary'],
    ['parking', 'bi-p-square', $parkingTotal > 0 ? $parkingFree . ' / ' . $parkingTotal : '—', $parkingTotal > 0 ? 'parqueaderos libres' : 'sin parqueaderos en la conformación', $parkingTotal > 0 && $parkingFree === 0 ? 'text-danger' : 'text-success'],
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1"><i class="bi bi-door-open me-2" aria-hidden="true"></i>Portería</h1>
        <p class="text-secondary mb-0">Registra visitantes y paquetes —avisamos de inmediato a los residentes del inmueble en el portal y por correo— y controla la ocupación de los parqueaderos internos.</p>
    </div>
</div>

<div class="row g-2 mb-3 gatehouse-kpis">
    <?php foreach ($kpis as [$kpiSection, $kpiIcon, $kpiValue, $kpiLabel, $kpiTone]): ?>
        <div class="col-sm-4">
            <a class="card card-body py-2 px-3 h-100 text-decoration-none text-body d-flex flex-row align-items-center gap-3<?= $kpiSection === $section ? ' border-primary' : '' ?>"
               href="<?= $escape($basePath . $tabs[$kpiSection][0]) ?>">
                <i class="bi <?= $kpiIcon ?> fs-3 <?= $kpiTone ?>" aria-hidden="true"></i>
                <span><strong class="fs-4 d-block lh-1 <?= $kpiTone ?>"><?= $escape($kpiValue) ?></strong><span class="small text-secondary"><?= $escape($kpiLabel) ?></span></span>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<ul class="nav nav-tabs mb-3">
    <?php foreach ($tabs as $tabKey => [$tabPath, $tabIcon, $tabLabel]): ?>
        <li class="nav-item">
            <a class="nav-link<?= $tabKey === $section ? ' active' : '' ?>"<?= $tabKey === $section ? ' aria-current="page"' : '' ?> href="<?= $escape($basePath . $tabPath) ?>">
                <i class="bi <?= $tabIcon ?> me-1" aria-hidden="true"></i><?= $escape($tabLabel) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (is_array($flash)): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="status"><?= $escape((string) $flash['message']) ?></div>
<?php endif; ?>
