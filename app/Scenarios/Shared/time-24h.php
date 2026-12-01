<?php

declare(strict_types=1);

/**
 * Campo de hora en formato de 24 horas (hora 00–23 y minutos 00/15/30/45) para el módulo de zonas comunes. Reemplaza
 * <input type="time">, cuyo selector y mensajes dependen del idioma del navegador (AM/PM y textos en inglés).
 * Envía el mismo valor «HH:MM» en un campo oculto con el nombre indicado, así el servidor no cambia.
 *
 * Variables: $time24 = [
 *   'name' => nombre del campo enviado, 'id' => prefijo de ids, 'label' => etiqueta, 'value' => 'HH:MM' o '',
 *   'from' => primera hora de la lista (0–23), 'to' => última hora (0–23), 'help' => texto de ayuda opcional,
 * ]. Necesita time-24h-script.php una vez en la página.
 */
$t = $time24;
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$current = is_string($t['value'] ?? null) && preg_match('/^([01]\d|2[0-3]):([0-5]\d)/', $t['value'], $m) === 1 ? [$m[1], $m[2]] : ['', ''];
$minutes = ['00', '15', '30', '45'];
// Un horario guardado con otros minutos (p. ej. 22:10) se conserva como opción.
if ($current[1] !== '' && !in_array($current[1], $minutes, true)) {
    $minutes[] = $current[1];
    sort($minutes);
}
$from = max(0, min(23, (int) ($t['from'] ?? 0)));
$to = max($from, min(23, (int) ($t['to'] ?? 23)));
if ($current[0] !== '') {
    $from = min($from, (int) $current[0]);
    $to = max($to, (int) $current[0]);
}
$id = (string) $t['id'];
$label = (string) $t['label'];
?>
<div data-time24 data-label="<?= $e($label) ?>">
<label class="form-label" for="<?= $e($id) ?>-hour"><?= $e($label) ?></label>
<div class="input-group flex-nowrap">
    <select class="form-select" id="<?= $e($id) ?>-hour" aria-label="<?= $e($label . ': hora (00 a 23)') ?>" required data-time24-hour
            <?= isset($t['help']) ? 'aria-describedby="' . $e($id) . '-help"' : '' ?>>
        <option value="">--</option>
        <?php for ($hour = $from; $hour <= $to; $hour++): ?>
            <?php $h = sprintf('%02d', $hour); ?>
            <option value="<?= $h ?>"<?= $h === $current[0] ? ' selected' : '' ?>><?= $h ?></option>
        <?php endfor; ?>
    </select>
    <span class="input-group-text px-2" aria-hidden="true">:</span>
    <select class="form-select" id="<?= $e($id) ?>-minute" aria-label="<?= $e($label . ': minutos') ?>" data-time24-minute>
        <?php foreach ($minutes as $minute): ?>
            <option value="<?= $minute ?>"<?= $minute === ($current[1] !== '' ? $current[1] : '00') ? ' selected' : '' ?>><?= $minute ?></option>
        <?php endforeach; ?>
    </select>
    <span class="input-group-text px-2">h</span>
</div>
<input type="hidden" name="<?= $e((string) $t['name']) ?>" value="<?= $e($current[0] !== '' ? $current[0] . ':' . $current[1] : '') ?>" data-time24-value>
<?php if (isset($t['help'])): ?><div class="form-text" id="<?= $e($id) ?>-help"><?= $e((string) $t['help']) ?></div><?php endif; ?>
</div>
