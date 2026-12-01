<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$section = 'visitors';
$now = new DateTimeImmutable('now');
/** «hace 5 min», «hace 2 h 10 min» desde una fecha Y-m-d H:i:s. */
$elapsed = static function (string $since) use ($now): string {
    $minutes = max(0, intdiv($now->getTimestamp() - (new DateTimeImmutable($since))->getTimestamp(), 60));
    if ($minutes < 60) {
        return 'hace ' . $minutes . ' min';
    }

    return 'hace ' . intdiv($minutes, 60) . ' h' . ($minutes % 60 > 0 ? ' ' . ($minutes % 60) . ' min' : '');
};
$time = static fn (?string $value): string => $value === null ? '' : substr($value, 11, 5);
?>
<section class="content">
    <?php require __DIR__ . '/partials/header.php'; ?>

    <?php if ($destinations === []): ?>
        <div class="alert alert-light border">Para registrar visitantes, el conjunto necesita su conformación (torres, apartamentos o casas) en <strong>Conformación de la copropiedad</strong>.</div>
    <?php endif; ?>

    <div class="row g-3">
        <?php if ($canWrite && $destinations !== []): ?>
            <div class="col-xl-4">
                <form class="card" method="post" action="<?= $escape($basePath) ?>/porteria/visitantes/registrar" data-disable-on-submit>
                    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Registrar llegada</h2></div>
                    <div class="card-body">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <div class="mb-3">
                            <label class="form-label" for="visit-unit">Inmueble que visita</label>
                            <input class="form-control" id="visit-unit" name="unit" list="gatehouse-units" required autocomplete="off"
                                   placeholder="Escribe p. ej. 101 y elige" aria-describedby="visit-unit-help">
                            <div class="form-text" id="visit-unit-help">Avisamos a quienes viven allí, en el portal y por correo.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="visit-name">Nombre del visitante</label>
                            <input class="form-control" id="visit-name" name="visitor_name" required minlength="3" maxlength="120" autocomplete="off">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="visit-document">Documento <span class="text-secondary small">(opcional)</span></label>
                            <input class="form-control" id="visit-document" name="document_number" maxlength="30" inputmode="text" autocomplete="off">
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-sm-5 col-xl-12 col-xxl-5">
                                <label class="form-label" for="visit-plate">Placa <span class="text-secondary small">(si trae vehículo)</span></label>
                                <input class="form-control text-uppercase font-monospace" id="visit-plate" name="vehicle_plate" maxlength="10" autocomplete="off" placeholder="ABC123">
                            </div>
                            <div class="col-sm-7 col-xl-12 col-xxl-7">
                                <label class="form-label" for="visit-spot">Parqueadero</label>
                                <select class="form-select" id="visit-spot" name="spot_id" aria-describedby="visit-spot-help">
                                    <option value="">Sin parqueadero</option>
                                    <?php foreach ($freeSpots as $spotId => $spotLabel): ?>
                                        <option value="<?= $escape((string) $spotId) ?>"><?= $escape($spotLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text" id="visit-spot-help"><?= count($freeSpots) ?> libre(s). Se libera al registrar la salida.</div>
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="visit-notes">Observaciones <span class="text-secondary small">(opcional)</span></label>
                            <input class="form-control" id="visit-notes" name="notes" maxlength="255" placeholder="Domicilio, técnico, familiar…">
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
                    <h2 class="card-title h6 mb-0 me-auto">Visitantes dentro del conjunto</h2>
                    <span class="badge text-bg-primary"><?= count($openVisits) ?></span>
                </div>
                <?php if ($openVisits === []): ?>
                    <div class="card-body text-secondary">No hay visitantes dentro en este momento.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($openVisits as $visit): ?>
                            <li class="list-group-item d-flex flex-wrap align-items-center gap-3">
                                <span class="gatehouse-avatar" aria-hidden="true"><i class="bi bi-person"></i></span>
                                <div class="me-auto">
                                    <div class="fw-semibold"><?= $escape((string) $visit['visitor_name']) ?>
                                        <?php if ((string) $visit['document_number'] !== ''): ?><span class="text-secondary small fw-normal">· <?= $escape((string) $visit['document_number']) ?></span><?php endif; ?>
                                    </div>
                                    <div class="small">
                                        <i class="bi bi-house-door me-1" aria-hidden="true"></i><?= $escape((string) $visit['unit_name']) ?>
                                        · llegó a las <?= $escape($time((string) $visit['arrived_at'])) ?> <span class="text-secondary">(<?= $escape($elapsed((string) $visit['arrived_at'])) ?>)</span>
                                    </div>
                                    <?php if ($visit['vehicle_plate'] !== null || (string) $visit['notes'] !== ''): ?>
                                        <div class="small text-secondary">
                                            <?php if ($visit['vehicle_plate'] !== null): ?>
                                                <span class="gatehouse-plate"><?= $escape((string) $visit['vehicle_plate']) ?></span>
                                                <?= $visit['spot_name'] !== null ? 'en ' . $escape((string) $visit['spot_name']) : 'sin parqueadero interno' ?>
                                            <?php endif; ?>
                                            <?= (string) $visit['notes'] !== '' ? ' · ' . $escape((string) $visit['notes']) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($canWrite): ?>
                                    <form method="post" action="<?= $escape($basePath) ?>/porteria/visitantes/salida"
                                          data-confirm="¿Registrar la salida de <?= $escape((string) $visit['visitor_name']) ?>?<?= $visit['spot_name'] !== null ? ' ' . $escape((string) $visit['spot_name']) . ' quedará libre.' : '' ?>">
                                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="visit_id" value="<?= (int) $visit['id'] ?>">
                                        <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Salida</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header d-flex align-items-center"><h2 class="card-title h6 mb-0 me-auto">Salidas de hoy</h2><a class="small" href="<?= $escape($basePath) ?>/porteria/historial?tipo=visitantes">Ver histórico</a></div>
                <?php if ($closedVisits === []): ?>
                    <div class="card-body text-secondary">Aún no hay salidas registradas hoy.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead><tr><th scope="col">Visitante</th><th scope="col">Inmueble</th><th scope="col">Llegó</th><th scope="col">Salió</th><th scope="col">Placa</th></tr></thead>
                            <tbody>
                                <?php foreach ($closedVisits as $visit): ?>
                                    <tr>
                                        <td><?= $escape((string) $visit['visitor_name']) ?></td>
                                        <td><?= $escape((string) $visit['unit_name']) ?></td>
                                        <td><?= $escape($time((string) $visit['arrived_at'])) ?></td>
                                        <td><?= $escape($time((string) $visit['left_at'])) ?></td>
                                        <td><?= $visit['vehicle_plate'] !== null ? '<span class="gatehouse-plate">' . $escape((string) $visit['vehicle_plate']) . '</span>' : '' ?></td>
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
