<?php

declare(strict_types=1);

/**
 * Selector de proveedor y ayudas de los campos SMTP, compartido por Configuración / Correo y Mi correo.
 * Al elegir un proveedor completa servidor, puerto y cifrado, y cambia las ayudas de usuario, contraseña y
 * remitente. Sin JavaScript el formulario sigue funcionando con las ayudas generales.
 *
 * Espera: $escape, $smtpIds (host, port, encryption, username, password, from => id del campo), $smtpHost (servidor
 *         guardado), $smtpEditable (bool), $oauthProviders (array).
 * Cada campo username/password/from debe tener debajo un .form-text con id "{id}-hint".
 */
use App\Modules\Configuration\MailProviderCatalog;

$providers = MailProviderCatalog::all();
$detected = MailProviderCatalog::detect($smtpHost);
$oauthLabels = ['google' => 'Google', 'microsoft' => 'Microsoft'];
$oauthAvailable = array_values(array_intersect(array_keys($oauthLabels), array_keys($oauthProviders ?? [])));
?>
<div class="col-12" data-smtp-assist
     data-host="<?= $escape($smtpIds['host']) ?>" data-port="<?= $escape($smtpIds['port']) ?>"
     data-encryption="<?= $escape($smtpIds['encryption']) ?>" data-username="<?= $escape($smtpIds['username']) ?>"
     data-password="<?= $escape($smtpIds['password']) ?>" data-from="<?= $escape($smtpIds['from']) ?>"
     data-oauth="<?= $escape(implode(',', $oauthAvailable)) ?>">
    <label for="<?= $escape($smtpIds['host']) ?>-provider" class="form-label">Proveedor de correo</label>
    <select id="<?= $escape($smtpIds['host']) ?>-provider" class="form-select" aria-describedby="<?= $escape($smtpIds['host']) ?>-provider-hint" <?= $smtpEditable ? '' : 'disabled' ?>>
        <option value="" <?= $detected === '' ? 'selected' : '' ?>>Elige tu proveedor…</option>
        <?php foreach ($providers as $key => $provider): ?>
            <option value="<?= $escape($key) ?>" <?= $detected === $key ? 'selected' : '' ?>><?= $escape($provider['label']) ?></option>
        <?php endforeach; ?>
        <option value="other" <?= $detected === 'other' ? 'selected' : '' ?>>Otro proveedor</option>
    </select>
    <div class="form-text" id="<?= $escape($smtpIds['host']) ?>-provider-hint">Al elegirlo se completan el servidor, el puerto y el cifrado, y cada campo te dice qué escribir.</div>
    <div class="alert alert-light border small mt-2 mb-0" data-smtp-help role="status" aria-live="polite" hidden></div>
</div>
<script type="application/json" id="<?= $escape($smtpIds['host']) ?>-providers"><?= json_encode($providers, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
<?php if ($smtpEditable): ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Los campos van después de este bloque: se espera a que el documento termine de cargarse.
document.addEventListener('DOMContentLoaded', () => {
    const box = document.querySelector('[data-smtp-assist]');
    if (!box) {
        return;
    }
    const field = (name) => document.getElementById(box.dataset[name]);
    const host = field('host'), port = field('port'), encryption = field('encryption');
    const username = field('username'), password = field('password'), from = field('from');
    const select = box.querySelector('select');
    const help = box.querySelector('[data-smtp-help]');
    const providers = JSON.parse(document.getElementById(box.dataset.host + '-providers').textContent);
    const oauth = box.dataset.oauth.split(',').filter(Boolean);
    const oauthLabels = { google: 'Google', microsoft: 'Microsoft' };
    const hints = { username, password, from };
    for (const input of Object.values(hints)) {
        const hint = document.getElementById(input.id + '-hint');
        if (hint) {
            hint.dataset.general = hint.textContent.trim();
        }
    }
    const knownHosts = Object.values(providers).flatMap((provider) => provider.hosts);

    const paragraph = (text, className = '') => {
        const element = document.createElement('p');
        element.className = 'mb-1 ' + className;
        element.textContent = text;
        return element;
    };

    const showHelp = (key) => {
        const provider = providers[key];
        for (const [name, input] of Object.entries(hints)) {
            const hint = document.getElementById(input.id + '-hint');
            if (hint) {
                hint.textContent = provider?.[name] || hint.dataset.general;
            }
        }
        help.replaceChildren();
        if (!provider) {
            help.hidden = true;
            return;
        }
        if (provider.warning) {
            help.append(paragraph('⚠ ' + provider.warning, 'fw-semibold text-warning-emphasis'));
        }
        if (provider.oauth && oauth.includes(provider.oauth) && !provider.warning) {
            help.append(paragraph('Más fácil: usa «Conectar con ' + oauthLabels[provider.oauth] + '» arriba; así no necesitas contraseña.'));
        }
        if (provider.note) {
            help.append(paragraph(provider.note));
        }
        if (provider.link) {
            const link = document.createElement('a');
            link.href = provider.link;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = provider.link_label + ' ↗';
            help.append(link);
        }
        help.hidden = help.childElementCount === 0;
    };

    const setValue = (input, value) => {
        if (input.value !== String(value)) {
            input.value = String(value);
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    select.addEventListener('change', () => {
        const provider = providers[select.value];
        showHelp(select.value);
        if (!provider) {
            return;
        }
        if (provider.host) {
            setValue(host, provider.host);
        } else if (knownHosts.includes(host.value.trim().toLowerCase())) {
            setValue(host, '');
            host.focus();
        }
        setValue(port, provider.port);
        setValue(encryption, provider.encryption);
        if (provider.fixed_username) {
            setValue(username, provider.fixed_username);
        } else if (Object.values(providers).some((other) => other.fixed_username && other.fixed_username === username.value.trim())) {
            setValue(username, '');
        }
    });

    // El puerto y el cifrado van juntos: 587 con STARTTLS y 465 con SSL/TLS.
    encryption.addEventListener('change', () => {
        if (['', '465', '587'].includes(port.value.trim())) {
            setValue(port, encryption.value === 'ssl' ? 465 : 587);
        }
    });
    port.addEventListener('change', () => {
        if (port.value.trim() === '465') {
            setValue(encryption, 'ssl');
        } else if (port.value.trim() === '587') {
            setValue(encryption, 'tls');
        }
    });

    // Si escriben el servidor a mano, se reconoce el proveedor para mostrar sus ayudas.
    host.addEventListener('change', () => {
        const value = host.value.trim().toLowerCase();
        const match = Object.entries(providers).find(([, provider]) => provider.hosts.includes(value))?.[0]
            ?? (/^email-smtp\.[a-z0-9-]+\.amazonaws\.com$/.test(value) ? 'ses' : (value ? 'other' : ''));
        if (match !== select.value) {
            select.value = match;
            showHelp(match);
        }
    });

    // La contraseña guardada solo se conserva con el mismo servidor, puerto y usuario (ver MailSettingsService::save).
    const passwordSaved = password.dataset.saved === '1';
    const passwordNotice = document.getElementById(password.id + '-changed');
    const checkPassword = () => {
        const changed = [host, port, username].some((input) => input.value.trim() !== input.defaultValue.trim());
        const mustRetype = passwordSaved && changed;
        password.required = !passwordSaved || mustRetype;
        if (passwordNotice) {
            passwordNotice.hidden = !mustRetype;
        }
    };
    [host, port, username].forEach((input) => input.addEventListener('input', checkPassword));

    // Si el usuario es un correo y aún no hay remitente, se propone el mismo.
    username.addEventListener('change', () => {
        if (from.value.trim() === '' && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(username.value.trim())) {
            setValue(from, username.value.trim());
        }
    });

    showHelp(select.value);
    checkPassword();
});
</script>
<?php endif; ?>
