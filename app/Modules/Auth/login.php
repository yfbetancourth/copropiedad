<?php

declare(strict_types=1);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$isResident = $destination === 'usuario';

// Errores del ingreso: se muestran en una ventana con título, qué hacer y acciones; el mismo texto queda junto al
// formulario al cerrarla (y sin JavaScript se ve solo ese aviso).
$errorKind = null;
if ($error !== null) {
    $errorKind = match (true) {
        $error === \App\Core\Tenant::unavailableMessage() => 'suspended',
        str_starts_with($error, 'Credenciales inválidas') => 'credentials',
        str_starts_with($error, 'Esta cuenta no tiene acceso') => 'no-access',
        default => 'other',
    };
}
$errorTitle = match ($errorKind) {
    'suspended' => 'Servicio no disponible',
    'credentials' => 'No pudimos iniciar sesión',
    'no-access' => 'Esta cuenta no tiene acceso aquí',
    default => 'Revisa los datos',
};
$errorIcon = $errorKind === 'suspended' ? 'bi-pause-circle' : 'bi-exclamation-circle-fill';
?>
<nav class="auth-switch" aria-label="Tipo de acceso">
    <a href="<?= $escape($basePath) ?>/login?destino=usuario"<?= $isResident ? ' aria-current="page"' : '' ?>><i class="bi bi-house-door me-1" aria-hidden="true"></i>Residente</a>
    <a href="<?= $escape($basePath) ?>/login?destino=admin"<?= !$isResident ? ' aria-current="page"' : '' ?>><i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Administración</a>
</nav>

<h1><?= $isResident ? 'Portal de residentes' : 'Panel administrativo' ?></h1>
<p class="lead-text"><?= $isResident
    ? 'Ingresa para ver tus inmuebles, pagar tus cuotas y leer tus mensajes.'
    : 'Ingresa para gestionar la cartera, la conformación y la comunicación de ' . $escape($propertyName) . '.' ?></p>

<?php if ($error !== null): ?>
    <div class="alert alert-<?= $errorKind === 'suspended' ? 'warning' : 'danger' ?> d-flex gap-2 align-items-start" id="login-error-inline">
        <i class="bi <?= $errorIcon ?> mt-1" aria-hidden="true"></i>
        <div><strong class="d-block"><?= $escape($errorTitle) ?></strong><?= $escape($error) ?></div>
    </div>

    <dialog class="modal" id="login-error" aria-labelledby="login-error-title" aria-describedby="login-error-text">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5 d-flex align-items-center gap-2" id="login-error-title">
                        <i class="bi <?= $errorIcon ?> <?= $errorKind === 'suspended' ? 'text-warning' : 'text-danger' ?>" aria-hidden="true"></i><?= $escape($errorTitle) ?>
                    </h2>
                    <button type="button" class="btn-close" command="close" commandfor="login-error" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p id="login-error-text" class="mb-0"><?= $escape($error) ?></p>
                    <?php if ($errorKind === 'credentials'): ?>
                        <ul class="small text-secondary mt-3 mb-0 ps-3">
                            <li>Escribe tu usuario o el correo con el que te registraron, sin espacios.</li>
                            <li>Revisa que Bloq Mayús esté apagado; usa el ojo para ver lo que escribes.</li>
                            <li>Tras 5 intentos fallidos la cuenta se bloquea 15 minutos.</li>
                        </ul>
                    <?php elseif ($errorKind === 'no-access'): ?>
                        <p class="small text-secondary mt-3 mb-0">
                            <?= $isResident
                                ? 'Si eres del equipo de la administración, entra por la pestaña «Administración».'
                                : 'Si eres residente, entra por la pestaña «Residente».' ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <?php if ($errorKind === 'credentials'): ?>
                        <a class="btn btn-outline-secondary" href="<?= $escape($basePath) ?>/forgot-password">Recuperar contraseña</a>
                    <?php elseif ($errorKind === 'no-access'): ?>
                        <a class="btn btn-outline-secondary" href="<?= $escape($basePath) ?>/login?destino=<?= $isResident ? 'admin' : 'usuario' ?>">Ir a <?= $isResident ? 'Administración' : 'Residente' ?></a>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary" command="close" commandfor="login-error" autofocus>
                        <?= $errorKind === 'suspended' ? 'Entendido' : 'Intentar de nuevo' ?>
                    </button>
                </div>
            </div>
        </div>
    </dialog>
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    // El formulario va después de este bloque: se espera a que el documento termine de cargarse.
    document.addEventListener('DOMContentLoaded', () => {
        // Se abre al cargar; al cerrarla, el cursor vuelve al campo que hay que corregir.
        const dialog = document.getElementById('login-error');
        if (!(dialog instanceof HTMLDialogElement) || typeof dialog.showModal !== 'function') return;
        const kind = <?= json_encode($errorKind, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        const field = document.getElementById(kind === 'credentials' && document.getElementById('identity').value !== '' ? 'password' : 'identity');
        dialog.addEventListener('close', () => {
            field?.focus();
            if (field && field.type === 'password') field.value = '';
        });
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
        dialog.showModal();
    });
    </script>
<?php endif; ?>
<?php if ($notice !== null): ?>
    <div class="alert alert-success d-flex gap-2 align-items-start" role="status">
        <i class="bi bi-check-circle-fill mt-1" aria-hidden="true"></i><div><?= $escape($notice) ?></div>
    </div>
<?php endif; ?>

<form method="post" action="<?= $escape($basePath) ?>/login" autocomplete="on" data-auth-form>
    <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
    <input type="hidden" name="destination" value="<?= $escape($destination) ?>">

    <div class="mb-3">
        <label for="identity" class="form-label">Usuario o correo electrónico</label>
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person" aria-hidden="true"></i></span>
            <input id="identity" name="identity" class="form-control" autocomplete="username" autocapitalize="none" spellcheck="false"<?= $errorKind === 'credentials' ? ' aria-invalid="true" aria-errormessage="login-error-inline"' : '' ?>
                   required autofocus value="<?= $escape(is_string($_POST['identity'] ?? null) ? $_POST['identity'] : '') ?>">
        </div>
    </div>

    <div class="mb-2">
        <div class="d-flex justify-content-between align-items-baseline">
            <label for="password" class="form-label">Contraseña</label>
            <a class="small" href="<?= $escape($basePath) ?>/forgot-password">¿Olvidaste tu contraseña?</a>
        </div>
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock" aria-hidden="true"></i></span>
            <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required aria-describedby="password-capslock"<?= $errorKind === 'credentials' ? ' aria-invalid="true" aria-errormessage="login-error-inline"' : '' ?>>
            <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Mostrar contraseña" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
        </div>
        <div id="password-capslock" class="form-text text-warning" data-capslock-for="password" hidden><i class="bi bi-capslock-fill me-1" aria-hidden="true"></i>Bloq Mayús está activado.</div>
    </div>

    <button class="btn btn-primary w-100 mt-3" type="submit" data-loading-label="Ingresando…">Iniciar sesión <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></button>
</form>

<p class="small text-secondary mt-4 mb-0">
    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Por seguridad, la cuenta se bloquea 15 minutos tras 5 intentos fallidos.
    <?php if ($isResident): ?>¿Aún no tienes cuenta? Solicítala a la administración.<?php endif; ?>
</p>
