<?php

declare(strict_types=1);

use App\Core\Csp;

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$section = 'parking';
$total = (int) $board['total'];
?>
<section class="content">
    <?php require __DIR__ . '/partials/header.php'; ?>

    <?php if ($total === 0): ?>
        <div class="alert alert-light border">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>La conformación del conjunto no tiene parqueaderos. Indica cuántos hay en
            <strong>Conformación de la copropiedad</strong> (pregunta «parqueaderos»): cada uno aparecerá aquí como una casilla con su ocupación en vivo.
        </div>
    <?php else: ?>
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-end gap-3 mb-2">
                    <div class="me-auto">
                        <div class="small text-secondary">Ocupación de los parqueaderos internos</div>
                        <div class="fs-4 fw-semibold lh-sm" id="parking-headline" aria-live="polite"></div>
                    </div>
                    <div class="small text-secondary text-end">
                        <span class="parking-live" id="parking-live"><span class="parking-live-dot" aria-hidden="true"></span><span id="parking-updated">En vivo</span></span>
                        <button class="btn btn-sm btn-outline-secondary ms-2" type="button" id="parking-refresh"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Actualizar</button>
                    </div>
                </div>
                <div class="parking-meter" id="parking-meter" role="img"></div>
                <ul class="parking-legend list-inline small mb-0 mt-2">
                    <li class="list-inline-item"><span class="parking-swatch is-free" aria-hidden="true"></span>Libre <strong id="legend-free"></strong></li>
                    <li class="list-inline-item"><span class="parking-swatch is-resident" aria-hidden="true"></span>Ocupado por residente <strong id="legend-resident"></strong></li>
                    <li class="list-inline-item"><span class="parking-swatch is-visitor" aria-hidden="true"></span>Ocupado por visitante <strong id="legend-visitor"></strong></li>
                    <li class="list-inline-item"><i class="bi bi-person-fill text-secondary" aria-hidden="true"></i> Privado (tiene propietario asignado) <strong id="legend-private"></strong></li>
                </ul>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-3" role="search">
            <div class="btn-group btn-group-sm" role="group" aria-label="Mostrar">
                <?php foreach (['all' => 'Todos', 'free' => 'Libres', 'occupied' => 'Ocupados', 'visitor' => 'Visitantes'] as $filterKey => $filterLabel): ?>
                    <input type="radio" class="btn-check" name="parking-filter" id="parking-filter-<?= $filterKey ?>" value="<?= $filterKey ?>"<?= $filterKey === 'all' ? ' checked' : '' ?>>
                    <label class="btn btn-outline-secondary" for="parking-filter-<?= $filterKey ?>"><?= $escape($filterLabel) ?></label>
                <?php endforeach; ?>
            </div>
            <label class="visually-hidden" for="parking-search">Buscar por placa, número o propietario</label>
            <input class="form-control form-control-sm parking-search" type="search" id="parking-search" placeholder="Buscar placa, número o propietario" autocomplete="off">
            <span class="small text-secondary" id="parking-count" aria-live="polite"></span>
        </div>

        <div id="parking-board" class="mb-3"></div>
        <p class="small text-secondary"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Los parqueaderos salen de la conformación del conjunto y su propietario, de la asignación de inmuebles. <?= $canWrite ? 'Toca una casilla libre para registrar la entrada de un vehículo, o una ocupada para registrar su salida.' : 'Toca una casilla para ver su detalle.' ?></p>
    <?php endif; ?>
</section>

<?php if ($total > 0): ?>
    <dialog class="modal" id="parking-in" aria-labelledby="parking-in-title">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="<?= $escape($basePath) ?>/porteria/parqueaderos/entrada" data-disable-on-submit>
                <div class="modal-header">
                    <h2 class="modal-title h5" id="parking-in-title">Entrada al parqueadero</h2>
                    <button type="button" class="btn-close" command="close" commandfor="parking-in" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="spot_id" id="parking-in-spot">
                    <p class="mb-3" id="parking-in-owner"></p>
                    <div class="mb-3">
                        <label class="form-label" for="parking-in-plate">Placa</label>
                        <input class="form-control form-control-lg text-uppercase font-monospace" id="parking-in-plate" name="vehicle_plate" required maxlength="10" autocomplete="off" placeholder="ABC123">
                    </div>
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Vehículo de</legend>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="kind" id="parking-in-resident" value="resident" checked>
                            <label class="btn btn-outline-danger" for="parking-in-resident"><i class="bi bi-house-door me-1" aria-hidden="true"></i>Residente</label>
                            <input type="radio" class="btn-check" name="kind" id="parking-in-visitor" value="visitor">
                            <label class="btn btn-outline-warning" for="parking-in-visitor"><i class="bi bi-person-walking me-1" aria-hidden="true"></i>Visitante</label>
                        </div>
                    </fieldset>
                    <div>
                        <label class="form-label" for="parking-in-unit">Inmueble <span class="text-secondary small">(opcional)</span></label>
                        <input class="form-control" id="parking-in-unit" name="unit" list="gatehouse-units" autocomplete="off" placeholder="Al que pertenece o visita">
                        <div class="form-text">Para un visitante que también entra a pie, regístralo en <a href="<?= $escape($basePath) ?>/porteria">Visitantes</a>: así se avisa al residente y el parqueadero se libera con su salida.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" command="close" commandfor="parking-in">Cancelar</button>
                    <button class="btn btn-primary" type="submit" data-loading-label="Registrando…">Registrar entrada</button>
                </div>
            </form>
        </div>
    </dialog>

    <dialog class="modal" id="parking-out" aria-labelledby="parking-out-title">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="<?= $escape($basePath) ?>/porteria/parqueaderos/salida" data-disable-on-submit>
                <div class="modal-header">
                    <h2 class="modal-title h5" id="parking-out-title">Parqueadero</h2>
                    <button type="button" class="btn-close" command="close" commandfor="parking-out" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="stay_id" id="parking-out-stay">
                    <p class="text-center mb-3"><span class="gatehouse-plate gatehouse-plate-lg" id="parking-out-plate"></span></p>
                    <dl class="row small mb-0" id="parking-out-details"></dl>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" command="close" commandfor="parking-out">Cerrar</button>
                    <?php if ($canWrite): ?>
                        <button class="btn btn-danger" type="submit" id="parking-out-submit" data-loading-label="Registrando…"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Registrar salida</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </dialog>

    <datalist id="gatehouse-units">
        <?php foreach ($destinations as $unitName): ?>
            <option value="<?= $escape($unitName) ?>"></option>
        <?php endforeach; ?>
    </datalist>

    <script type="application/json" id="parking-data"><?= json_encode($board, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script nonce="<?= Csp::nonce() ?>">
    (() => {
        'use strict';
        const stateUrl = <?= json_encode($basePath . '/porteria/parqueaderos/estado', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>;
        const canWrite = <?= $canWrite ? 'true' : 'false' ?>;
        const REFRESH_MS = 15000;
        const IDLE_LIMIT_MS = 20 * 60 * 1000; // sin actividad, deja de consultar: la sesión expira a los 30 minutos
        const kindLabels = { resident: 'Residente', visitor: 'Visitante' };

        const board = document.getElementById('parking-board');
        const search = document.getElementById('parking-search');
        const count = document.getElementById('parking-count');
        const updated = document.getElementById('parking-updated');
        const live = document.getElementById('parking-live');
        let data = JSON.parse(document.getElementById('parking-data').textContent);
        let filter = 'all';
        let lastUpdate = Date.now();
        let lastActivity = Date.now();
        let stopped = false;

        const el = (tag, className, text) => {
            const node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        };
        const percent = (part, whole) => whole > 0 ? Math.round((part / whole) * 100) : 0;
        const stateOf = (spot) => spot.stay === null ? 'free' : spot.stay.kind;

        /** Barra apilada: residentes, visitantes y libres, con su proporción. */
        const meter = (container, spots) => {
            const total = spots.length;
            const resident = spots.filter((s) => s.stay?.kind === 'resident').length;
            const visitor = spots.filter((s) => s.stay?.kind === 'visitor').length;
            const free = total - resident - visitor;
            container.replaceChildren();
            [['is-resident', resident], ['is-visitor', visitor], ['is-free', free]].forEach(([cls, value]) => {
                if (value === 0) return;
                const part = el('span', 'parking-meter-part ' + cls);
                part.style.width = (value / total * 100) + '%';
                container.append(part);
            });
            container.setAttribute('aria-label', `${total - free} de ${total} ocupados: ${resident} de residentes, ${visitor} de visitantes; ${free} libres`);
            return { total, resident, visitor, free };
        };

        const matches = (spot) => {
            const state = stateOf(spot);
            if (filter === 'free' && state !== 'free') return false;
            if (filter === 'occupied' && state === 'free') return false;
            if (filter === 'visitor' && state !== 'visitor') return false;
            const term = search.value.trim().toLowerCase().replace(/[\s-]/g, '');
            if (term === '') return true;
            const haystack = [spot.name, spot.short, spot.owner, spot.stay?.plate ?? '', spot.stay?.unit ?? '', spot.stay?.visitor ?? '']
                .join(' ').toLowerCase().replace(/[\s-]/g, '');
            return haystack.includes(term);
        };

        const tile = (spot) => {
            const state = stateOf(spot);
            const button = el('button', 'parking-tile is-' + state);
            button.type = 'button';
            button.dataset.spot = spot.id;
            const number = el('span', 'parking-tile-number', spot.short);
            const status = el('span', 'parking-tile-status', spot.stay === null ? 'Libre' : spot.stay.plate);
            button.append(number, status);
            if (spot.owner !== '') {
                const owner = el('i', 'bi bi-person-fill parking-tile-owner');
                owner.setAttribute('aria-hidden', 'true');
                button.append(owner);
            }
            const description = spot.stay === null
                ? `${spot.name}, libre${spot.owner !== '' ? ', privado de ' + spot.owner : ''}`
                : `${spot.name}, ocupado por ${kindLabels[spot.stay.kind].toLowerCase()}, placa ${spot.stay.plate}, desde las ${spot.stay.since}`;
            button.setAttribute('aria-label', description);
            button.title = description;
            button.addEventListener('click', () => open(spot));
            return button;
        };

        const render = () => {
            const focused = document.activeElement?.dataset?.spot;
            const all = data.groups.flatMap((group) => group.spots);
            const totals = meter(document.getElementById('parking-meter'), all);
            document.getElementById('parking-headline').textContent =
                `${totals.free} libres · ${totals.total - totals.free} de ${totals.total} ocupados (${percent(totals.total - totals.free, totals.total)} %)`;
            document.getElementById('legend-free').textContent = totals.free;
            document.getElementById('legend-resident').textContent = totals.resident;
            document.getElementById('legend-visitor').textContent = totals.visitor;
            document.getElementById('legend-private').textContent = data.private;

            board.replaceChildren();
            let shown = 0;
            data.groups.forEach((group) => {
                const visible = group.spots.filter(matches);
                if (visible.length === 0) return;
                shown += visible.length;
                const section = el('section', 'parking-group card card-body mb-3');
                const header = el('div', 'd-flex flex-wrap align-items-center gap-2 mb-2');
                const free = group.spots.filter((s) => s.stay === null).length;
                header.append(el('h2', 'h6 mb-0 me-auto', group.name));
                header.append(el('span', 'small text-secondary', `${free} libres de ${group.spots.length}`));
                const mini = el('div', 'parking-meter parking-meter-sm');
                meter(mini, group.spots);
                const grid = el('div', 'parking-grid mt-2');
                visible.forEach((spot) => grid.append(tile(spot)));
                section.append(header, mini, grid);
                board.append(section);
            });
            if (shown === 0) board.append(el('p', 'text-secondary', 'Ningún parqueadero coincide con la búsqueda.'));
            count.textContent = shown === all.length ? '' : `${shown} de ${all.length}`;
            if (focused) board.querySelector(`[data-spot="${CSS.escape(focused)}"]`)?.focus();
        };

        /* ---- Diálogos ---- */
        const open = (spot) => {
            if (spot.stay === null) {
                if (!canWrite) return;
                document.getElementById('parking-in-title').textContent = `Entrada a ${spot.name}`;
                document.getElementById('parking-in-spot').value = spot.id;
                document.getElementById('parking-in-owner').textContent = spot.owner !== ''
                    ? `Parqueadero privado de ${spot.owner}.` : 'Parqueadero sin propietario asignado (comunal o de visitantes).';
                document.getElementById('parking-in-plate').value = '';
                document.getElementById('parking-in-unit').value = '';
                document.getElementById('parking-in').showModal();
                document.getElementById('parking-in-plate').focus();
                return;
            }
            const stay = spot.stay;
            document.getElementById('parking-out-title').textContent = spot.name;
            document.getElementById('parking-out-stay').value = stay.id;
            document.getElementById('parking-out-plate').textContent = stay.plate;
            const details = document.getElementById('parking-out-details');
            details.replaceChildren();
            const now = new Date();
            const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
            [
                ['Vehículo de', kindLabels[stay.kind]],
                ['Visitante', stay.visitor],
                ['Inmueble', stay.unit],
                ['Entró', (stay.date === today ? 'hoy' : stay.date.split('-').reverse().join('/')) + ' a las ' + stay.since],
                ['Propietario del parqueadero', spot.owner],
            ].forEach(([term, value]) => {
                if (!value) return;
                details.append(el('dt', 'col-5 text-secondary fw-normal', term), el('dd', 'col-7 mb-1', value));
            });
            document.getElementById('parking-out').showModal();
        };

        /* ---- Actualización automática ---- */
        const refresh = async () => {
            if (stopped) return;
            try {
                const response = await fetch(stateUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok || !(response.headers.get('Content-Type') ?? '').includes('application/json')) {
                    throw new Error('session');
                }
                data = await response.json();
                lastUpdate = Date.now();
                live.classList.remove('is-paused');
                // No se redibuja mientras un diálogo está abierto: se haría al cerrarlo.
                if (!document.querySelector('dialog[open]')) render();
            } catch {
                stopped = true;
                live.classList.add('is-paused');
                updated.textContent = 'Sin conexión o la sesión terminó: recarga la página';
            }
        };
        const tick = () => {
            if (stopped) return;
            if (Date.now() - lastActivity > IDLE_LIMIT_MS) {
                live.classList.add('is-paused');
                updated.textContent = 'En pausa por inactividad';
                return;
            }
            const seconds = Math.round((Date.now() - lastUpdate) / 1000);
            updated.textContent = seconds < 5 ? 'En vivo · actualizado ahora' : `En vivo · hace ${seconds} s`;
        };
        ['pointerdown', 'keydown', 'scroll'].forEach((type) => document.addEventListener(type, () => {
            const wasIdle = Date.now() - lastActivity > IDLE_LIMIT_MS;
            lastActivity = Date.now();
            if (wasIdle) refresh();
        }, { passive: true }));
        setInterval(() => {
            if (document.visibilityState === 'visible' && Date.now() - lastActivity <= IDLE_LIMIT_MS) refresh();
        }, REFRESH_MS);
        setInterval(tick, 1000);
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refresh(); });
        document.querySelectorAll('dialog').forEach((dialog) => dialog.addEventListener('close', render));
        document.getElementById('parking-refresh').addEventListener('click', () => { stopped = false; refresh(); });

        document.querySelectorAll('input[name="parking-filter"]').forEach((radio) => radio.addEventListener('change', () => { filter = radio.value; render(); }));
        search.addEventListener('input', render);
        render();
    })();
    </script>
<?php endif; ?>
