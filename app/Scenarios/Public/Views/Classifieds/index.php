<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$operationLabels = ['sale' => 'En venta', 'rent' => 'En arriendo', 'purchase' => 'Busca comprar'];
$operationCounts = array_count_values(array_map(static fn (array $listing): string => (string) $listing['operation'], $listings));

// Secciones por categoría de inmueble: primero en el orden de la caracterización del conjunto; luego las que
// queden de clasificados anteriores (una categoría que ya no está en la caracterización).
$groups = [];
foreach ($listings as $listing) {
    $groups[(string) ($listing['property_type'] ?: 'Otro')][] = $listing;
}
// PHP convierte en entero una clave como «101»: se vuelve a texto para las funciones con tipos estrictos.
$order = array_map('strval', array_values(array_unique([
    ...array_values(array_intersect($categories ?? [], array_map('strval', array_keys($groups)))),
    ...array_map('strval', array_keys($groups)),
])));
$slug = static fn (string $name): string => 'categoria-' . substr(md5($name), 0, 8);
?>
<section class="catalog-shell">
    <header class="catalog-intro">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span> Comunidad</p>
            <h1>Clasificados de <em>inmuebles</em></h1>
            <p>Ofertas en venta y en arriendo, y búsquedas de compra, compartidas por los residentes de <?= $escape($propertyName) ?>.</p>
        </div>
        <a class="button button-dark" href="<?= $escape($basePath) ?>/login?destino=usuario">Publicar desde mi portal <span aria-hidden="true">↗</span></a>
    </header>

    <?php if ($listings === []): ?>
        <div class="catalog-empty">
            <span class="empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M4 20V10l8-6 8 6v10H4Z"/><path d="M9 20v-6h6v6"/></svg></span>
            <h2>Aún no hay clasificados publicados</h2>
            <p>Vuelve pronto, o inicia sesión en el portal para compartir una oferta o una búsqueda.</p>
            <a class="button button-outline" href="<?= $escape($basePath) ?>/login?destino=usuario">Entrar al portal de residentes <span aria-hidden="true">↗</span></a>
        </div>
    <?php else: ?>
        <div class="catalog-toolbar">
            <div class="catalog-filter-rows">
                <?php if (count($order) > 1): ?>
                    <?php // Sin JavaScript son enlaces a cada sección; con JavaScript filtran. ?>
                    <nav class="catalog-filters" aria-label="Categorías de inmueble" data-filter-group="category">
                        <p class="catalog-filter-label">Categoría</p>
                        <a class="filter-chip" href="#clasificados-lista" data-filter="all" aria-pressed="true">Todas <span><?= count($listings) ?></span></a>
                        <?php foreach ($order as $category): ?>
                            <a class="filter-chip" href="#<?= $escape($slug($category)) ?>" data-filter="<?= $escape($category) ?>" aria-pressed="false"><?= $escape($category) ?> <span><?= count($groups[$category]) ?></span></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
                <div class="catalog-filters" role="group" aria-label="Tipo de publicación" data-filter-group="operation" hidden>
                    <p class="catalog-filter-label">Publicación</p>
                    <button type="button" class="filter-chip" data-filter="all" aria-pressed="true">Todas</button>
                    <?php foreach ($operationLabels as $key => $label): ?>
                        <?php if (($operationCounts[$key] ?? 0) > 0): ?>
                            <button type="button" class="filter-chip" data-filter="<?= $escape($key) ?>" aria-pressed="false"><?= $escape($label) ?> <span><?= (int) $operationCounts[$key] ?></span></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
            <p class="catalog-count" aria-live="polite"><span data-visible-count><?= count($listings) ?></span> publicación(es)</p>
        </div>

        <div id="clasificados-lista">
        <?php foreach ($order as $category): ?>
            <section class="catalog-category" data-category="<?= $escape($category) ?>" aria-labelledby="<?= $escape($slug($category)) ?>">
                <h2 class="catalog-category-title" id="<?= $escape($slug($category)) ?>"><?= $escape($category) ?> <span data-category-count><?= count($groups[$category]) ?></span></h2>
                <div class="catalog-grid">
                    <?php foreach ($groups[$category] as $listing): ?>
                        <?php
                        $operation = $operationLabels[$listing['operation']] ?? 'Clasificado';
                        $amount = is_numeric($listing['price'] ?? null)
                            ? '$ ' . number_format((float) $listing['price'], 0, ',', '.')
                            : null;
                        $cover = $listing['images'][0] ?? null;
                        ?>
                        <article class="catalog-card" data-operation="<?= $escape((string) $listing['operation']) ?>">
                            <div class="catalog-card-image">
                                <?php if ($cover !== null): ?>
                                    <img src="<?= $escape($basePath) ?>/clasificados/imagen?id=<?= (int) $cover['id'] ?>"
                                         alt="<?= $escape('Foto del inmueble: ' . $listing['title']) ?>"
                                         width="720" height="500" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="catalog-image-empty" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M4 20V10l8-6 8 6v10H4Z"/><path d="M9 20v-6h6v6"/></svg></span>
                                <?php endif; ?>
                                <span class="catalog-operation catalog-operation-<?= $escape((string) $listing['operation']) ?>"><?= $escape($operation) ?></span>
                                <?php if (count($listing['images']) > 1): ?><span class="catalog-image-count"><?= count($listing['images']) ?> fotos</span><?php endif; ?>
                            </div>
                            <?php if (count($listing['images']) > 1): ?>
                                <div class="catalog-thumbnails" aria-label="Más fotos de <?= $escape($listing['title']) ?>">
                                    <?php foreach (array_slice($listing['images'], 1, 4) as $image): ?>
                                        <img src="<?= $escape($basePath) ?>/clasificados/imagen?id=<?= (int) $image['id'] ?>" alt="Otra foto de <?= $escape($listing['title']) ?>" width="160" height="110" loading="lazy" decoding="async">
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="catalog-card-body">
                                <p class="catalog-kicker"><?= $escape($category) ?></p>
                                <h3><?= $escape($listing['title']) ?></h3>
                                <?php if ($amount !== null): ?>
                                    <p class="catalog-price"><?php if ($listing['operation'] === 'purchase'): ?><small>Presupuesto</small> <?php endif; ?><?= $escape($amount) ?> <small>COP<?= $listing['operation'] === 'rent' ? ' / mes' : '' ?></small></p>
                                <?php endif; ?>
                                <p class="catalog-description"><?= nl2br($escape($listing['description'])) ?></p>
                                <?php if ($listing['contact_name'] !== null || $listing['contact_email'] !== null || $listing['contact_phone'] !== null): ?>
                                    <div class="catalog-contact">
                                        <h4>Contacto</h4>
                                        <?php if ($listing['contact_name'] !== null): ?><p><?= $escape($listing['contact_name']) ?></p><?php endif; ?>
                                        <div class="catalog-contact-actions">
                                            <?php if ($listing['contact_phone'] !== null): ?><a class="contact-chip" href="tel:<?= $escape(preg_replace('/[^0-9+]/', '', $listing['contact_phone']) ?: '') ?>">Llamar · <?= $escape($listing['contact_phone']) ?></a><?php endif; ?>
                                            <?php if ($listing['contact_email'] !== null): ?><a class="contact-chip" href="mailto:<?= $escape($listing['contact_email']) ?>">Escribir correo</a><?php endif; ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <p class="catalog-no-contact">El residente no autorizó publicar datos de contacto.</p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
        </div>
        <script nonce="<?= \App\Core\Csp::nonce() ?>">
        (() => {
            // Dos filtros que se combinan: categoría (sección) y tipo de publicación (tarjeta).
            const groups = {
                category: document.querySelector('[data-filter-group="category"]'),
                operation: document.querySelector('[data-filter-group="operation"]'),
            };
            const active = { category: 'all', operation: 'all' };
            const sections = document.querySelectorAll('.catalog-category');
            const counter = document.querySelector('[data-visible-count]');
            if (groups.operation && groups.operation.querySelectorAll('[data-filter]').length > 2) {
                groups.operation.hidden = false; // con un solo tipo de publicación no hace falta filtrar
            }

            const apply = () => {
                let total = 0;
                sections.forEach((section) => {
                    const inCategory = active.category === 'all' || section.dataset.category === active.category;
                    let visible = 0;
                    section.querySelectorAll('.catalog-card').forEach((card) => {
                        const show = inCategory && (active.operation === 'all' || card.dataset.operation === active.operation);
                        card.hidden = !show;
                        if (show) visible++;
                    });
                    section.hidden = visible === 0;
                    const count = section.querySelector('[data-category-count]');
                    if (count) count.textContent = String(visible);
                    total += visible;
                });
                if (counter) counter.textContent = String(total);
            };

            Object.entries(groups).forEach(([name, group]) => {
                group?.addEventListener('click', (event) => {
                    const chip = event.target.closest('[data-filter]');
                    if (!chip) return;
                    event.preventDefault();
                    active[name] = chip.dataset.filter;
                    group.querySelectorAll('[data-filter]').forEach((item) => item.setAttribute('aria-pressed', String(item === chip)));
                    apply();
                });
            });
        })();
        </script>
    <?php endif; ?>
</section>
