<?php

declare(strict_types=1);

namespace App\Modules\Configuration;

/**
 * Convierte el error técnico de PHPMailer en una indicación que el administrador pueda seguir. El texto original
 * solo va al registro del servidor: puede incluir respuestas del proveedor que no conviene mostrar.
 */
final class SmtpErrorExplainer
{
    /** @param array<string, mixed> $settings datos con los que se intentó enviar (host, port, encryption, from_address) */
    public static function explain(string $error, array $settings): string
    {
        $host = (string) ($settings['host'] ?? '');
        $port = (int) ($settings['port'] ?? 0);
        $encryption = (string) ($settings['encryption'] ?? '');
        $provider = MailProviderCatalog::detect($host);
        $message = strtolower($error);

        if (str_contains($message, 'could not authenticate') || preg_match('/\b(535|534|530)\b/', $message) === 1) {
            return match ($provider) {
                'gmail' => 'Google rechazó el usuario o la contraseña. Gmail exige una contraseña de aplicación de 16 letras (no la contraseña con la que entras); créala en tu cuenta de Google y vuelve a guardarla.',
                'outlook' => 'Microsoft rechazó el acceso: las cuentas de Outlook.com y Hotmail ya no permiten el SMTP con contraseña. Conecta la cuenta con Microsoft.',
                'microsoft365' => 'Microsoft 365 rechazó el acceso. Revisa la contraseña y pide al administrador de Microsoft 365 que active el «SMTP autenticado» en el buzón, o conecta la cuenta con Microsoft.',
                'sendgrid' => 'SendGrid rechazó el acceso. El usuario debe ser la palabra apikey y la contraseña, una clave de API con permiso «Mail Send».',
                'brevo' => 'Brevo rechazó el acceso. El usuario es el «Login» SMTP (termina en @smtp-brevo.com) y la contraseña, una clave SMTP, no la de tu cuenta.',
                'yahoo' => 'Yahoo rechazó el usuario o la contraseña. La contraseña con la que entras a Yahoo no sirve: en login.yahoo.com/account/security elige «Generar contraseña de aplicación», ponle un nombre (por ejemplo, Copropiedad), copia las 16 letras, pégalas aquí con tu dirección completa de Yahoo como usuario y vuelve a guardar.',
                'icloud' => 'Apple rechazó el usuario o la contraseña. Usa tu dirección principal de iCloud (no un alias) y una contraseña específica de app creada en account.apple.com › Inicio de sesión y seguridad; la contraseña de tu Apple ID no sirve.',
                'zoho' => 'Zoho rechazó el usuario o la contraseña. Usa la dirección completa; si tienes verificación en dos pasos, crea una contraseña específica de aplicación en accounts.zoho.com › Seguridad. Revisa también que el servidor sea el de tu región (.com, .eu o .in).',
                default => 'El proveedor rechazó el usuario o la contraseña. Revísalos; si tu proveedor ofrece contraseñas de aplicación, usa una.',
            };
        }
        if (str_contains($message, 'could not connect') || str_contains($message, 'connect() failed') || str_contains($message, 'failed to connect')) {
            $expected = $encryption === 'ssl' ? 465 : 587;
            $portHint = $port !== $expected
                ? sprintf(' Con %s el puerto habitual es %d.', $encryption === 'ssl' ? 'SSL/TLS' : 'STARTTLS', $expected)
                : '';

            return sprintf('No se pudo conectar a %s por el puerto %d. Revisa el servidor, el puerto y el cifrado.%s', $host, $port, $portHint);
        }
        if (str_contains($message, 'from address failed') || str_contains($message, 'sender address rejected') || preg_match('/\b(550|553|554)\b.*(sender|from)/', $message) === 1) {
            return sprintf('El proveedor no permite enviar como %s. Usa la dirección de la cuenta o un remitente verificado en el proveedor.', (string) ($settings['from_address'] ?? ''));
        }
        if (str_contains($message, 'starttls') || str_contains($message, 'ssl') || str_contains($message, 'tls')) {
            return 'Falló la conexión cifrada. Prueba la otra opción de cifrado: STARTTLS va con el puerto 587 y SSL/TLS con el 465.';
        }
        if (str_contains($message, 'recipient') || str_contains($message, 'data not accepted')) {
            return 'El proveedor aceptó la conexión pero rechazó el mensaje. Revisa el remitente y los límites de envío de tu cuenta.';
        }

        return 'No se pudo enviar el correo. Verifica los datos del proveedor y su conexión SMTP.';
    }
}
