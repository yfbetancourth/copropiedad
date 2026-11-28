<?php

declare(strict_types=1);

$escape = static fn (mixed $value): string => htmlspecialchars(
    is_scalar($value) ? (string) $value : '',
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
$canWrite = \App\Core\Authorization::hasPermission($actor, 'configuracion.correo', 2);
$connectedAccount = $connectedAccount ?? null;
$oauthProviders = $oauthProviders ?? [];
$testRecipients = $testRecipients ?? [(string) $actor['email']];
$mailReady = $connectedAccount !== null || $settings['host'] !== ''
    && filter_var($settings['port'], FILTER_VALIDATE_INT) !== false
    && (int) $settings['port'] >= 1
    && (int) $settings['port'] <= 65535
    && $settings['username'] !== ''
    && ($settings['password_configured'] || ($settings['using_platform'] ?? false))
    && in_array($settings['encryption'], ['tls', 'ssl'], true)
    && filter_var($settings['from_address'], FILTER_VALIDATE_EMAIL) !== false;
$recipientLabel = static function (string $address) use ($actor, $settings, $connectedAccount): string {
    $roles = [];
    if (strcasecmp($address, (string) $actor['email']) === 0) {
        $roles[] = 'tu correo';
    }
    if (strcasecmp($address, (string) $settings['from_address']) === 0) {
        $roles[] = 'el remitente';
    }
    if ($connectedAccount !== null && strcasecmp($address, (string) $connectedAccount['email']) === 0) {
        $roles[] = 'la cuenta conectada';
    }

    return $address . ($roles !== [] ? ' (' . implode(', ', $roles) . ')' : '');
};

?>
<section class="content">
    <div class="mb-3">
        <h1 class="h3 mb-1"><i class="bi bi-envelope-at me-2" aria-hidden="true"></i>Configuración de correo</h1>
        <p class="text-secondary mb-0">Configura y prueba el correo de la copropiedad. Esta cuenta también se usa para la recuperación de acceso.</p>
    </div>

    <?php if (is_array($flash)): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>"><?= $escape($flash['message']) ?></div>
    <?php endif; ?>

    <?php
    $connectPath = '/configuracion/correo/conectar';
    $disconnectPath = '/configuracion/correo/desconectar';
    $accountDescription = 'Los avisos, las notas de cobro y la recuperación de acceso del conjunto salen desde esta cuenta.';
    require __DIR__ . '/partials/mail-connect.php';
    ?>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <h2 class="card-title mb-0"><?= $connectedAccount !== null ? 'Servidor SMTP (no se usa mientras haya una cuenta conectada)' : 'Otra opción: servidor SMTP' ?></h2>
                    <span class="badge text-bg-<?= $mailReady ? 'success' : 'warning' ?>" role="status">
                        <?= $mailReady ? 'Configuración lista para probar' : 'Configuración incompleta' ?>
                    </span>
                </div>
                <form method="post" action="<?= $escape($basePath) ?>/configuracion/correo/guardar" autocomplete="off" id="mail-settings-form">
                    <div class="card-body">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="test_recipient" id="mail-save-test-recipient" value="<?= $escape($actor['email']) ?>">
                        <?php if (($settings['using_platform'] ?? false) && !$settings['password_configured']): ?>
                            <div class="alert alert-secondary small">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Por ahora el conjunto envía con la cuenta general de la plataforma. Para usar una cuenta propia, completa estos datos con su contraseña y guárdalos.
                            </div>
                        <?php endif; ?>
                        <div class="row g-3">
                            <?php
                            $smtpIds = ['host' => 'mail-host', 'port' => 'mail-port', 'encryption' => 'mail-encryption',
                                'username' => 'mail-username', 'password' => 'mail-password', 'from' => 'mail-from-address'];
                            $smtpHost = (string) $settings['host'];
                            $smtpEditable = $canWrite;
                            require __DIR__ . '/partials/smtp-assist.php';
                            ?>
                            <div class="col-md-8">
                                <label for="mail-host" class="form-label">Servidor SMTP</label>
                                <input id="mail-host" name="host" class="form-control" maxlength="253" required value="<?= $escape($settings['host']) ?>" <?= $canWrite ? '' : 'readonly' ?> placeholder="smtp.ejemplo.com" spellcheck="false" autocapitalize="off" aria-describedby="mail-host-hint">
                                <div class="form-text" id="mail-host-hint">El servidor de salida que indica tu proveedor, sin «https://» ni puerto.</div>
                            </div>
                            <div class="col-md-4">
                                <label for="mail-port" class="form-label">Puerto</label>
                                <input id="mail-port" name="port" type="number" inputmode="numeric" class="form-control" min="1" max="65535" step="1" required value="<?= $escape($settings['port']) ?>" <?= $canWrite ? '' : 'readonly' ?> aria-describedby="mail-port-hint">
                                <div class="form-text" id="mail-port-hint">587 con STARTTLS o 465 con SSL/TLS.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="mail-encryption" class="form-label">Cifrado</label>
                                <select id="mail-encryption" name="encryption" class="form-select" <?= $canWrite ? '' : 'disabled' ?> aria-describedby="mail-encryption-hint">
                                    <option value="tls" <?= $settings['encryption'] === 'tls' ? 'selected' : '' ?>>STARTTLS (recomendado, puerto 587)</option>
                                    <option value="ssl" <?= $settings['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL/TLS (normalmente, puerto 465)</option>
                                </select>
                                <div class="form-text" id="mail-encryption-hint">Al cambiarlo se ajusta el puerto.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="mail-username" class="form-label">Usuario del proveedor</label>
                                <input id="mail-username" name="username" class="form-control" maxlength="254" required value="<?= $escape($settings['username']) ?>" <?= $canWrite ? '' : 'readonly' ?> autocomplete="off" spellcheck="false" autocapitalize="off" aria-describedby="mail-username-hint">
                                <div class="form-text" id="mail-username-hint">Casi siempre es la dirección de correo completa de la cuenta.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="mail-password" class="form-label">Contraseña o clave de aplicación</label>
                                <div class="input-group">
                                    <input id="mail-password" name="password" type="password" class="form-control" maxlength="512" <?= $canWrite ? '' : 'readonly' ?> autocomplete="new-password" data-saved="<?= $settings['password_configured'] ? '1' : '0' ?>" placeholder="<?= $settings['password_configured'] ? '•••••••• (guardada)' : 'Ingresa la contraseña SMTP' ?>" <?= $settings['password_configured'] ? '' : 'required' ?> aria-describedby="mail-password-hint mail-password-saved mail-password-changed">
                                    <?php if ($canWrite): ?>
                                        <button class="btn btn-outline-secondary" type="button" id="toggle-mail-password" aria-controls="mail-password" aria-pressed="false">Mostrar</button>
                                    <?php endif; ?>
                                </div>
                                <div class="form-text" id="mail-password-hint">Si tu proveedor ofrece contraseñas o claves de aplicación, usa una en lugar de la contraseña con la que inicias sesión.</div>
                                <div class="form-text" id="mail-password-saved">Se guarda cifrada y nunca vuelve a mostrarse.<?= $settings['password_configured'] ? ' Déjala vacía para conservar la guardada.' : '' ?></div>
                                <div class="form-text text-warning-emphasis fw-semibold" id="mail-password-changed" hidden>Cambiaste el servidor, el puerto o el usuario: escribe de nuevo la contraseña.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="mail-from-address" class="form-label">Correo remitente</label>
                                <input id="mail-from-address" name="from_address" type="email" class="form-control" maxlength="254" required value="<?= $escape($settings['from_address']) ?>" <?= $canWrite ? '' : 'readonly' ?> spellcheck="false" autocapitalize="off" aria-describedby="mail-from-address-hint">
                                <div class="form-text" id="mail-from-address-hint">La dirección que verán los residentes. Debe ser de la cuenta configurada; si no, el proveedor puede rechazar el envío o mandarlo a spam.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="mail-from-name" class="form-label">Nombre del remitente</label>
                                <input id="mail-from-name" name="from_name" class="form-control" maxlength="160" value="<?= $escape($settings['from_name']) ?>" <?= $canWrite ? '' : 'readonly' ?> placeholder="Administración de la copropiedad" aria-describedby="mail-from-name-hint">
                                <div class="form-text" id="mail-from-name-hint">El nombre que aparece junto al correo en la bandeja de entrada, por ejemplo el del conjunto.</div>
                            </div>
                        </div>
                    </div>
                    <?php if ($canWrite): ?>
                        <div class="card-footer d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" type="submit" data-loading-label="Guardando...">Guardar configuración de correo</button>
                            <button class="btn btn-outline-primary" type="submit" name="then_test" value="1" data-loading-label="Guardando y enviando...">Guardar y enviar prueba</button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card card-info card-outline">
                <div class="card-header"><h2 class="card-title">Probar envío</h2></div>
                <div class="card-body">
                    <p class="text-secondary">Envía un mensaje real para comprobar que la cuenta funciona.</p>
                    <dl class="small mb-3">
                        <dt>Se probará</dt>
                        <dd class="mb-2">
                            <?php if ($connectedAccount !== null): ?>
                                La cuenta conectada <strong><?= $escape($connectedAccount['email']) ?></strong>.
                            <?php elseif ($settings['host'] !== ''): ?>
                                <span data-test-summary><?= $escape($settings['host'] . ':' . $settings['port']) ?>, desde <?= $escape($settings['from_address'] !== '' ? $settings['from_address'] : 'sin remitente') ?></span>
                            <?php else: ?>
                                Aún no hay servidor configurado.
                            <?php endif; ?>
                        </dd>
                    </dl>
                    <?php if ($canWrite): ?>
                        <label for="mail-test-recipient" class="form-label">Enviar la prueba a</label>
                        <select id="mail-test-recipient" name="test_recipient" form="mail-test-form" class="form-select" aria-describedby="mail-test-recipient-hint">
                            <?php foreach ($testRecipients as $address): ?>
                                <option value="<?= $escape($address) ?>" <?= strcasecmp($address, (string) $actor['email']) === 0 ? 'selected' : '' ?>><?= $escape($recipientLabel($address)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="mail-test-recipient-hint">Solo direcciones propias del conjunto: tu correo, el remitente o la cuenta conectada.</div>
                    <?php else: ?>
                        <p class="mb-0"><strong>Destinatario:</strong> <?= $escape($actor['email']) ?></p>
                    <?php endif; ?>
                    <div class="alert alert-warning small mt-3 mb-0" id="mail-unsaved" role="status" hidden>
                        Tienes cambios sin guardar. La prueba los guardará primero; si no, probaría la configuración anterior.
                    </div>
                    <?php if (!$mailReady): ?>
                        <p class="small text-secondary mt-3 mb-0" id="mail-incomplete">Completa los campos obligatorios y usa «Guardar y enviar prueba».</p>
                    <?php endif; ?>
                </div>
                <?php if ($canWrite): ?>
                    <div class="card-footer">
                        <form method="post" action="<?= $escape($basePath) ?>/configuracion/correo/probar" id="mail-test-form">
                            <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                            <button class="btn btn-outline-primary" type="submit" id="mail-test-button" data-loading-label="Enviando..." <?= $mailReady ? '' : 'disabled' ?>>Enviar correo de prueba</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php if ($canWrite): ?>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(() => {
    document.getElementById('toggle-mail-password')?.addEventListener('click', function () {
        const password = document.getElementById('mail-password');
        const isVisible = password.type === 'text';
        password.type = isVisible ? 'password' : 'text';
        this.textContent = isVisible ? 'Mostrar' : 'Ocultar';
        this.setAttribute('aria-pressed', String(!isVisible));
    });

    // La prueba usa la configuración guardada. Con cambios sin guardar, el botón de prueba guarda primero
    // (envía el formulario con «then_test») para que la prueba salga con los datos nuevos.
    const form = document.getElementById('mail-settings-form');
    const testForm = document.getElementById('mail-test-form');
    const testButton = document.getElementById('mail-test-button');
    const recipient = document.getElementById('mail-test-recipient');
    const saveRecipient = document.getElementById('mail-save-test-recipient');
    const unsaved = document.getElementById('mail-unsaved');
    const from = document.getElementById('mail-from-address');
    const savedFrom = from.defaultValue.trim().toLowerCase();
    const fromOption = [...recipient.options].find((option) => option.value.toLowerCase() === savedFrom) ?? null;
    const readyWhenSaved = !testButton.disabled;
    const initialState = new FormData(form);
    const isDirty = () => [...new FormData(form)].some(([name, value]) => name !== 'test_recipient' && initialState.get(name) !== value);

    const syncRecipient = () => {
        saveRecipient.value = recipient.value;
    };
    recipient.addEventListener('change', syncRecipient);
    syncRecipient();

    const refresh = () => {
        const dirty = isDirty();
        unsaved.hidden = !dirty;
        testButton.disabled = !dirty && !readyWhenSaved;
        testButton.textContent = dirty ? 'Guardar y enviar prueba' : 'Enviar correo de prueba';
        // Al cambiar el remitente, la prueba puede ir a la dirección nueva (se guarda antes de probar).
        const newFrom = from.value.trim();
        if (dirty && from.checkValidity() && newFrom !== '' && newFrom.toLowerCase() !== savedFrom) {
            let option = recipient.querySelector('option[data-new-from]');
            if (!option) {
                option = new Option('', '');
                option.dataset.newFrom = '1';
                recipient.append(option);
            }
            option.value = newFrom;
            option.textContent = newFrom + ' (el nuevo remitente)';
            if (fromOption && recipient.value === fromOption.value) {
                recipient.value = newFrom;
            }
        } else {
            recipient.querySelector('option[data-new-from]')?.remove();
        }
        syncRecipient();
    };
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);

    testForm.addEventListener('submit', (event) => {
        if (!isDirty()) {
            return;
        }
        event.preventDefault();
        if (!form.reportValidity()) {
            return;
        }
        syncRecipient();
        form.requestSubmit(form.querySelector('button[name="then_test"]'));
    });
})();
</script>
<?php endif; ?>
