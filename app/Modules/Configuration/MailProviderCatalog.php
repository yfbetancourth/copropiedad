<?php

declare(strict_types=1);

namespace App\Modules\Configuration;

/**
 * Datos SMTP de los proveedores de correo más usados, para prellenar el formulario y orientar cada campo.
 * Revisado en noviembre de 2026 con la documentación oficial de cada proveedor:
 *  - Google: Gmail y Workspace ya no aceptan la contraseña normal («apps menos seguras» se retiró); exigen una
 *    contraseña de aplicación, que requiere verificación en dos pasos.
 *  - Microsoft: Outlook.com y Hotmail ya no aceptan contraseña por SMTP (solo OAuth). En Microsoft 365, el SMTP con
 *    contraseña se desactiva por defecto a finales de diciembre de 2026; los inquilinos nuevos ya no lo tienen.
 *  - Brevo, SendGrid, Mailgun y Amazon SES usan claves o credenciales SMTP propias, no la contraseña de la cuenta.
 *
 * Solo es ayuda de interfaz: no se guarda en la base. El proveedor se deduce del servidor guardado.
 */
final class MailProviderCatalog
{
    /**
     * @return array<string, array{label: string, host: string, port: int, encryption: string, hosts: list<string>,
     *     username: string, password: string, from: string, note: string, warning: string, oauth: string,
     *     link: string, link_label: string, fixed_username: string}>
     */
    public static function all(): array
    {
        $providers = [
            'gmail' => [
                'label' => 'Gmail o Google Workspace',
                'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp.gmail.com'],
                'username' => 'Tu dirección completa de Gmail o de Workspace, por ejemplo administracion@gmail.com.',
                'password' => 'Una contraseña de aplicación de 16 letras. Créala en tu cuenta de Google (requiere la verificación en dos pasos). La contraseña con la que entras a Gmail no funciona. Puedes pegarla con o sin espacios.',
                'from' => 'La misma dirección de la cuenta, o un alias que hayas verificado en Gmail («Enviar como»).',
                'note' => 'Límite aproximado: 500 correos al día en Gmail personal y 2.000 en Google Workspace.',
                'warning' => '',
                'oauth' => 'google',
                'link' => 'https://myaccount.google.com/apppasswords',
                'link_label' => 'Crear la contraseña de aplicación',
            ],
            'microsoft365' => [
                'label' => 'Microsoft 365 (Exchange Online)',
                'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp.office365.com'],
                'username' => 'Tu dirección completa de Microsoft 365.',
                'password' => 'La contraseña del buzón. Con verificación en dos pasos, una contraseña de aplicación si tu organización las permite.',
                'from' => 'La misma dirección del buzón, o una para la que tengas permiso «Enviar como».',
                'note' => 'El administrador de Microsoft 365 debe tener activado el «SMTP autenticado» en ese buzón.',
                'warning' => 'Microsoft desactiva por defecto el SMTP con contraseña a finales de diciembre de 2026, y los inquilinos nuevos ya no lo tienen. Para que no deje de funcionar, conecta la cuenta con Microsoft (arriba).',
                'oauth' => 'microsoft',
                'link' => 'https://learn.microsoft.com/es-es/exchange/clients-and-mobile-in-exchange-online/authenticated-client-smtp-submission',
                'link_label' => 'Cómo activar el SMTP autenticado',
            ],
            'outlook' => [
                'label' => 'Outlook.com o Hotmail (personal)',
                'host' => 'smtp-mail.outlook.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp-mail.outlook.com', 'smtp.live.com'],
                'username' => 'Tu dirección completa de Outlook.com, Hotmail o Live.',
                'password' => 'Microsoft ya no acepta contraseñas para enviar por SMTP desde cuentas personales.',
                'from' => 'La misma dirección de la cuenta.',
                'note' => '',
                'warning' => 'Las cuentas personales de Outlook.com y Hotmail ya no permiten el SMTP con contraseña, ni siquiera con contraseña de aplicación. Usa «Conectar con Microsoft» (arriba).',
                'oauth' => 'microsoft',
                'link' => '',
                'link_label' => '',
            ],
            'yahoo' => [
                'label' => 'Yahoo Mail',
                'host' => 'smtp.mail.yahoo.com', 'port' => 465, 'encryption' => 'ssl',
                'hosts' => ['smtp.mail.yahoo.com'],
                'username' => 'Tu dirección completa de Yahoo.',
                'password' => 'Una contraseña de aplicación de 16 letras: en la seguridad de tu cuenta de Yahoo, «Generar contraseña de aplicación». La contraseña con la que entras a Yahoo no funciona. Puedes pegarla con o sin espacios.',
                'from' => 'La misma dirección de la cuenta.',
                'note' => '', 'warning' => '', 'oauth' => '',
                'link' => 'https://login.yahoo.com/account/security',
                'link_label' => 'Seguridad de la cuenta de Yahoo',
            ],
            'icloud' => [
                'label' => 'iCloud Mail',
                'host' => 'smtp.mail.me.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp.mail.me.com'],
                'username' => 'Tu dirección principal de iCloud (por ejemplo, nombre@icloud.com), no un alias.',
                'password' => 'Una contraseña específica de app, que creas en tu cuenta de Apple (requiere la autenticación de dos factores). Cópiala tal como aparece, con sus guiones.',
                'from' => 'Tu dirección de iCloud o un alias de esa cuenta.',
                'note' => '', 'warning' => '', 'oauth' => '',
                'link' => 'https://support.apple.com/es-es/102654',
                'link_label' => 'Cómo crear una contraseña específica de app',
            ],
            'zoho' => [
                'label' => 'Zoho Mail',
                'host' => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl',
                'hosts' => ['smtp.zoho.com', 'smtppro.zoho.com', 'smtp.zoho.eu', 'smtppro.zoho.eu', 'smtp.zoho.in', 'smtppro.zoho.in'],
                'username' => 'Tu dirección completa de Zoho.',
                'password' => 'La contraseña de la cuenta o, si tienes verificación en dos pasos, una contraseña específica de aplicación.',
                'from' => 'La misma dirección de la cuenta.',
                'note' => 'Con un dominio propio en Zoho, el servidor es smtppro.zoho.com. Si tu cuenta está en Europa o India, termina en .eu o .in.',
                'warning' => '', 'oauth' => '',
                'link' => 'https://www.zoho.com/mail/help/zoho-smtp.html',
                'link_label' => 'Configuración SMTP de Zoho',
            ],
            'brevo' => [
                'label' => 'Brevo (antes Sendinblue)',
                'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp-relay.brevo.com', 'smtp-relay.sendinblue.com'],
                'username' => 'El «Login» SMTP de Brevo (termina en @smtp-brevo.com). Está en Configuración › SMTP y API.',
                'password' => 'Una clave SMTP de Brevo. No es la contraseña de tu cuenta ni una clave de API. Cópiala sin espacios.',
                'from' => 'Un remitente o dominio verificado en Brevo.',
                'note' => '', 'warning' => '', 'oauth' => '',
                'link' => 'https://app.brevo.com/settings/keys/smtp',
                'link_label' => 'Abrir SMTP y API en Brevo',
            ],
            'sendgrid' => [
                'label' => 'SendGrid (Twilio)',
                'host' => 'smtp.sendgrid.net', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp.sendgrid.net'],
                'username' => 'Escribe literalmente la palabra apikey.',
                'password' => 'Una clave de API de SendGrid con permiso de envío de correo («Mail Send»).',
                'from' => 'Un remitente o dominio verificado en SendGrid.',
                'note' => '', 'warning' => '', 'oauth' => '',
                'link' => 'https://app.sendgrid.com/settings/api_keys',
                'link_label' => 'Crear la clave de API',
            ],
            'mailgun' => [
                'label' => 'Mailgun',
                'host' => 'smtp.mailgun.org', 'port' => 587, 'encryption' => 'tls',
                'hosts' => ['smtp.mailgun.org', 'smtp.eu.mailgun.org'],
                'username' => 'El usuario SMTP del dominio, por ejemplo postmaster@mg.tudominio.com.',
                'password' => 'La contraseña SMTP de ese usuario, en la configuración del dominio en Mailgun.',
                'from' => 'Una dirección del dominio que verificaste en Mailgun.',
                'note' => 'Si tu cuenta de Mailgun está en la región de Europa, el servidor es smtp.eu.mailgun.org.',
                'warning' => '', 'oauth' => '',
                'link' => 'https://app.mailgun.com/',
                'link_label' => 'Abrir Mailgun',
            ],
            'ses' => [
                'label' => 'Amazon SES',
                'host' => 'email-smtp.us-east-1.amazonaws.com', 'port' => 587, 'encryption' => 'tls',
                'hosts' => [],
                'username' => 'El usuario SMTP que genera SES. No es tu clave de acceso de AWS.',
                'password' => 'La contraseña SMTP que SES muestra una sola vez al generar las credenciales.',
                'from' => 'Una identidad (dirección o dominio) verificada en SES. En modo de pruebas (sandbox), el destinatario también debe estar verificado.',
                'note' => 'Cambia us-east-1 en el servidor por la región de tu cuenta de SES.',
                'warning' => '', 'oauth' => '',
                'link' => 'https://docs.aws.amazon.com/es_es/ses/latest/dg/smtp-credentials.html',
                'link_label' => 'Obtener las credenciales SMTP',
            ],
            'hosting' => [
                'label' => 'Correo de mi hosting (cPanel, Hostinger, etc.)',
                'host' => '', 'port' => 465, 'encryption' => 'ssl',
                'hosts' => ['smtp.hostinger.com'],
                'username' => 'La dirección completa del buzón, por ejemplo administracion@tuconjunto.com.',
                'password' => 'La contraseña de ese buzón.',
                'from' => 'La misma dirección del buzón.',
                'note' => 'El servidor suele ser mail.tudominio.com (cPanel) o smtp.hostinger.com (Hostinger). Tu proveedor de hosting lo indica en la configuración del correo.',
                'warning' => '', 'oauth' => '',
                'link' => '',
                'link_label' => '',
            ],
        ];

        $providers['sendgrid']['fixed_username'] = 'apikey';

        return array_map(static fn (array $provider): array => $provider + ['fixed_username' => ''], $providers);
    }

    /** Clave del proveedor que corresponde a un servidor guardado, o 'other'. */
    public static function detect(string $host): string
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return '';
        }
        foreach (self::all() as $key => $provider) {
            if (in_array($host, $provider['hosts'], true)) {
                return $key;
            }
        }

        return preg_match('/^email-smtp\.[a-z0-9-]+\.amazonaws\.com$/D', $host) === 1 ? 'ses' : 'other';
    }

    /** Proveedores que solo aceptan contraseñas de aplicación, que nunca llevan espacios. */
    private const APP_PASSWORD_ONLY = ['gmail', 'yahoo', 'icloud'];

    /**
     * Google, Yahoo y Apple muestran la contraseña de aplicación en grupos («abcd efgh ijkl mnop») y al copiarla
     * se pegan los espacios, que el servidor rechaza. Para esos proveedores se quitan; en los demás la contraseña
     * se deja tal cual, porque una contraseña normal sí puede tener espacios.
     */
    public static function normalizePassword(string $host, string $password): string
    {
        return in_array(self::detect($host), self::APP_PASSWORD_ONLY, true)
            ? (string) preg_replace('/\s+/u', '', $password)
            : $password;
    }
}
