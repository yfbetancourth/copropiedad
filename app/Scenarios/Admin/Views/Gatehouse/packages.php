<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$section = 'packages';
$today = new DateTimeImmutable('today');
/** «hoy 14:05», «ayer 09:30» o «lun 24/11 18:00». */
$when = static function (string $value) use ($today): string {
    $date = new DateTimeImmutable($value);
    $days = (int) $today->diff($date->setTime(0, 0))->format('%r%a');
    $prefix = match ($days) {
        0 => 'hoy',
        -1 => 'ayer',
        default => ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'][(int) $date->format('w')] . ' ' . $date->format('d/m'),
    };

    return $prefix . ' ' . $date->format('H:i');
};
?>
<section class="content">
    <?php require __DIR__ . '/partials/header.php'; ?>

    <?php if ($destinations === []): ?>
        <div class="alert alert-light border">Para registrar paquetes, el conjunto necesita su conformación (torres, apartamentos o casas) en <strong>Conformación de la copropiedad</strong>.</div>
    <?php endif; ?>

    <div class="row g-3">
        <?php if ($canWrite && $destinations !== []): ?>
            <div class="col-xl-4">
                <form class="card" method="post" action="<?= $escape($basePath) ?>/porteria/paquetes/registrar" data-disable-on-submit>
                    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>Recibir paquete</h2></div>
                    <div class="card-body">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <div class="mb-3">
                            <label class="form-label" for="package-unit">Inmueble destinatario</label>
                            <input class="form-control" id="package-unit" name="unit" list="gatehouse-units" required autocomplete="off" placeholder="Escribe p. ej. 101 y elige">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="package-description">Descripción</label>
                            <input class="form-control" id="package-description" name="description" required minlength="3" maxlength="160" placeholder="Caja mediana, sobre, bolsa…">
                        </div>
                        <div>
                            <label class="form-label" for="package-carrier">Transportadora o remitente <span class="text-secondary small">(opcional)</span></label>
                            <input class="form-control" id="package-carrier" name="carrier" maxlength="80" list="gatehouse-carriers" autocomplete="off">
                            <datalist id="gatehouse-carriers">
                                <?php foreach (['Servientrega', 'Interrapidísimo', 'Coordinadora', 'Envía', 'TCC', 'Deprisa', '4-72', 'DHL', 'FedEx', 'Mercado Libre', 'Amazon', 'Rappi', 'Domicilio'] as $carrier): ?>
                                    <option value="<?= $escape($carrier) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button class="btn btn-primary w-100" type="submit" data-loading-label="Registrando…"><i class="bi bi-bell me-1" aria-hidden="true"></i>Registrar y avisar</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="<?= $canWrite && $destinations !== [] ? 'col-xl-8' : 'col-12' ?>">
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center">
                    <h2 class="card-title h6 mb-0 me-auto">Por entregar</h2>
                    <span class="badge text-bg-warning"><?= count($waiting) ?></span>
                </div>
                <?php if ($waiting === []): ?>
                    <div class="card-body text-secondary">No hay paquetes esperando en portería.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($waiting as $package): ?>
                            <?php
                            $packageId = (int) $package['id'];
                            $waitingDays = (int) $today->diff((new DateTimeImmutable((string) $package['received_at']))->setTime(0, 0))->format('%a');
                            ?>
                            <li class="list-group-item">
                                <div class="d-flex flex-wrap align-items-center gap-3">
                                    <span class="gatehouse-avatar gatehouse-avatar-package" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                                    <div class="me-auto">
                                        <div class="fw-semibold"><?= $escape((string) $package['unit_name']) ?></div>
                                        <div class="small"><?= $escape((string) $package['description']) ?><?= (string) $package['carrier'] !== '' ? ' · ' . $escape((string) $package['carrier']) : '' ?></div>
                                        <div class="small text-secondary">Recibido <?= $escape($when((string) $package['received_at'])) ?>
                                            <?php if ($waitingDays >= 3): ?><span class="badge text-bg-danger ms-1"><?= $waitingDays ?> días esperando</span><?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($canWrite): ?>
                                        <form class="d-flex gap-2" method="post" action="<?= $escape($basePath) ?>/porteria/paquetes/entregar">
                                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                            <input type="hidden" name="package_id" value="<?= $packageId ?>">
                                            <label class="visually-hidden" for="deliver-to-<?= $packageId ?>">Quién recibe</label>
                                            <input class="form-control form-control-sm" id="deliver-to-<?= $packageId ?>" name="delivered_to" required minlength="3" maxlength="120" placeholder="Quién recibe">
                                            <button class="btn btn-success btn-sm text-nowrap" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Entregar</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header d-flex align-items-center"><h2 class="card-title h6 mb-0 me-auto">Entregados en los últimos 7 días</h2><a class="small" href="<?= $escape($basePath) ?>/porteria/historial?tipo=paquetes">Ver histórico</a></div>
                <?php if ($delivered === []): ?>
                    <div class="card-body text-secondary">Sin entregas recientes.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead><tr><th scope="col">Inmueble</th><th scope="col">Paquete</th><th scope="col">Recibido</th><th scope="col">Entregado</th><th scope="col">A</th></tr></thead>
                            <tbody>
                                <?php foreach ($delivered as $package): ?>
                                    <tr>
                                        <td><?= $escape((string) $package['unit_name']) ?></td>
                                        <td><?= $escape((string) $package['description']) ?><?= (string) $package['carrier'] !== '' ? ' <span class="text-secondary small">· ' . $escape((string) $package['carrier']) . '</span>' : '' ?></td>
                                        <td class="text-nowrap"><?= $escape($when((string) $package['received_at'])) ?></td>
                                        <td class="text-nowrap"><?= $escape($when((string) $package['delivered_at'])) ?></td>
                                        <td><?= $escape((string) $package['delivered_to']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <datalist id="gatehouse-units">
        <?php foreach ($destinations as $unitName): ?>
            <option value="<?= $escape($unitName) ?>"></option>
        <?php endforeach; ?>
    </datalist>
</section>
