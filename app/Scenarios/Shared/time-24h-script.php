<?php

declare(strict_types=1);

/**
 * Comportamiento de los campos de hora de 24 horas (time-24h.php) y mensajes de validación en español para los
 * formularios con [data-es-validation]: el navegador mostraría los suyos en su idioma (a menudo en inglés).
 *
 * En el <form>, opcionalmente:
 *   data-time-order="campoInicio,campoFin"  el fin debe ser posterior al inicio (nombres de los campos ocultos).
 *   data-opens="HH:MM" data-closes="HH:MM"  las horas deben quedar dentro de ese horario.
 *   data-max-hours="N"                     duración máxima entre inicio y fin.
 * Se incluye una sola vez por página.
 */
?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
document.addEventListener('DOMContentLoaded', () => {
    const toMinutes = (value) => /^\d{2}:\d{2}$/.test(value) ? Number(value.slice(0, 2)) * 60 + Number(value.slice(3)) : null;
    const hhmm = (minutes) => String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');

    // Cada campo de 24 horas escribe «HH:MM» en su campo oculto.
    document.querySelectorAll('[data-time24]').forEach((box) => {
        const hour = box.querySelector('[data-time24-hour]');
        const minute = box.querySelector('[data-time24-minute]');
        const value = box.querySelector('[data-time24-value]');
        const sync = () => { value.value = hour.value === '' ? '' : hour.value + ':' + minute.value; };
        hour.addEventListener('change', sync);
        minute.addEventListener('change', sync);
        sync();
    });

    document.querySelectorAll('form[data-es-validation]').forEach((form) => {
        const fieldValue = (name) => form.querySelector(`[name="${name}"]`)?.value ?? '';
        const hourSelectFor = (name) => form.querySelector(`[name="${name}"]`)?.closest('[data-time24]')?.querySelector('[data-time24-hour]');
        const labelFor = (name) => form.querySelector(`[name="${name}"]`)?.closest('[data-time24]')?.dataset.label ?? '';

        // Mensajes en español para los campos obligatorios y con límites.
        const messageFor = (field) => {
            const v = field.validity;
            if (v.valueMissing) return field.tagName === 'SELECT' ? 'Elige una opción de la lista.' : 'Completa este campo.';
            if (v.rangeUnderflow) return `El valor mínimo es ${field.min}.`;
            if (v.rangeOverflow) return `El valor máximo es ${field.max}.`;
            if (v.tooShort) return `Escribe al menos ${field.minLength} caracteres.`;
            if (v.tooLong) return `Escribe máximo ${field.maxLength} caracteres.`;
            if (v.typeMismatch || v.badInput || v.stepMismatch) return 'Revisa el valor de este campo.';
            return '';
        };
        form.addEventListener('invalid', (event) => {
            const field = event.target;
            if (!field.validity.customError) field.setCustomValidity(messageFor(field));
        }, true);
        form.addEventListener('input', (event) => { if (!event.target.dataset.timeRule) event.target.setCustomValidity?.(''); }, true);
        form.addEventListener('change', (event) => { if (!event.target.dataset.timeRule) event.target.setCustomValidity?.(''); }, true);

        // Reglas entre horas: orden, horario y duración. El servidor vuelve a validar todo al guardar.
        const order = (form.dataset.timeOrder ?? '').split(',').filter(Boolean);
        const check = () => {
            if (order.length !== 2) return true;
            const [startName, endName] = order;
            const start = toMinutes(fieldValue(startName));
            const end = toMinutes(fieldValue(endName));
            const startSelect = hourSelectFor(startName);
            const endSelect = hourSelectFor(endName);
            [startSelect, endSelect].forEach((select) => { if (select) { select.dataset.timeRule = '1'; select.setCustomValidity(''); } });
            if (start === null || end === null) return true;
            const opens = toMinutes(form.dataset.opens ?? '');
            const closes = toMinutes(form.dataset.closes ?? '');
            const maxHours = Number(form.dataset.maxHours ?? 0);
            let problem = null;
            let target = endSelect;
            if (opens !== null && start < opens) {
                problem = `Este espacio abre a las ${hhmm(opens)}.`; target = startSelect;
            } else if (closes !== null && end > closes) {
                problem = `Este espacio cierra a las ${hhmm(closes)}.`;
            } else if (end <= start) {
                problem = `«${labelFor(endName)}» debe ser posterior a «${labelFor(startName)}».`;
            } else if (maxHours > 0 && end - start > maxHours * 60) {
                problem = `Cada reserva puede durar máximo ${maxHours} ${maxHours === 1 ? 'hora' : 'horas'}.`;
            }
            if (problem && target) {
                target.setCustomValidity(problem);
                return false;
            }
            return true;
        };
        form.addEventListener('change', check);
        form.addEventListener('submit', (event) => {
            if (!check()) {
                event.preventDefault();
                event.stopImmediatePropagation();
                form.reportValidity();
            }
        }, true);
    });
});
</script>
