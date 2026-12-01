<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$days = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
$when = static function (string $value) use ($days): string {
    $date = new DateTimeImmutable($value);
    $today = new DateTimeImmutable('today');
    $prefix = match ($date->format('Y-m-d')) {
        $today->format('Y-m-d') => 'hoy',
        $today->modify('-1 day')->format('Y-m-d') => 'ayer',
        default => $days[(int) $date->format('w')] . ' ' . $date->format('d/m'),
    };

    return $prefix . ' a las ' . $date->format('H:i');
};
$waiting = array_values(array_filter($gatehouse['packages'], static fn (array $package): bool => $package['delivered_at'] === null));
$delivered = array_values(array_filter($gatehouse['packages'], static fn (array $package): bool => $package['delivered_at'] !== null));
$inside = array_values(array_filter($gatehouse['visits'], static fn (array $visit): bool => $visit['left_at'] === null));
$past = array_values(array_filter($gatehouse['visits'], static fn (array $visit): bool => $visit['left_at'] !== null));
?>
<section class="content">
    <div class="mb-3">
        <h1 class="h3 mb-1"><i class="bi bi-door-open me-2" aria-hidden="true"></i>Portería</h1>
        <p class="text-secondary mb-0">Paquetes que te esperan y visitas anunciadas en portería para tus inmuebles. Cuando llega algo nuevo te avisamos aquí, en la campana y por correo.</p>
    </div>

    <?php if (!$gatehouse['has_units']): ?>
        <div class="alert alert-light border">Aún no tienes inmuebles vinculados a tu cuenta. Cuando la administración te asigne uno, verás aquí sus paquetes y visitas.</div>
    <?php else: ?>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100<?= $waiting !== [] ? ' card-warning card-outline' : '' ?>">
                    <div class="card-header d-flex align-items-center">
                        <h2 class="card-title h6 mb-0 me-auto"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>Paquetes por recoger</h2>
                        <span class="badge text-bg-warning"><?= count($waiting) ?></span>
                    </div>
                    <?php if ($waiting === []): ?>
                        <div class="card-body text-secondary">No tienes paquetes esperando en portería.</div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($waiting as $package): ?>
                                <li class="list-group-item d-flex gap-3 align-items-center">
                                    <span class="gatehouse-avatar gatehouse-avatar-package" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                                    <div>
                                        <div class="fw-semibold"><?= $escape((string) $package['description']) ?><?= (string) $package['carrier'] !== '' ? ' <span class="fw-normal text-secondary">· ' . $escape((string) $package['carrier']) . '</span>' : '' ?></div>
                                        <div class="small text-secondary"><?= $escape((string) $package['unit_name']) ?> · recibido <?= $escape($when((string) $package['received_at'])) ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="card-footer small text-secondary">Recógelos en portería; quien los reciba queda registrado.</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center">
                        <h2 class="card-title h6 mb-0 me-auto"><i class="bi bi-person-walking me-1" aria-hidden="true"></i>Visitas en el conjunto</h2>
                        <span class="badge text-bg-primary"><?= count($inside) ?></span>
                    </div>
                    <?php if ($inside === []): ?>
                        <div class="card-body text-secondary">No tienes visitas dentro del conjunto en este momento.</div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($inside as $visit): ?>
                                <li class="list-group-item d-flex gap-3 align-items-center">
                                    <span class="gatehouse-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>
                                    <div>
                                        <div class="fw-semibold"><?= $escape((string) $visit['visitor_name']) ?></div>
                                        <div class="small text-secondary"><?= $escape((string) $visit['unit_name']) ?> · llegó <?= $escape($when((string) $visit['arrived_at'])) ?>
                                            <?= $visit['vehicle_plate'] !== null ? ' · <span class="gatehouse-plate">' . $escape((string) $visit['vehicle_plate']) . '</span>' : '' ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header"><h2 class="card-title h6 mb-0">Últimos 30 días</h2></div>
                    <?php if ($delivered === [] && $past === []): ?>
                        <div class="card-body text-secondary">Sin movimientos recientes en portería.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped align-middle mb-0">
                                <thead><tr><th scope="col">Qué</th><th scope="col">Detalle</th><th scope="col">Inmueble</th><th scope="col">Cuándo</th></tr></thead>
                                <tbody>
                                    <?php foreach ($delivered as $package): ?>
                                        <tr>
                                            <td><i class="bi bi-box-seam me-1" aria-hidden="true"></i>Paquete</td>
                                            <td><?= $escape((string) $package['description']) ?> · entregado a <?= $escape((string) $package['delivered_to']) ?></td>
                                            <td><?= $escape((string) $package['unit_name']) ?></td>
                                            <td class="text-nowrap"><?= $escape($when((string) $package['delivered_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php foreach ($past as $visit): ?>
                                        <tr>
                                            <td><i class="bi bi-person-walking me-1" aria-hidden="true"></i>Visita</td>
                                            <td><?= $escape((string) $visit['visitor_name']) ?> · salió <?= $escape(substr((string) $visit['left_at'], 11, 5)) ?></td>
                                            <td><?= $escape((string) $visit['unit_name']) ?></td>
                                            <td class="text-nowrap"><?= $escape($when((string) $visit['arrived_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>
