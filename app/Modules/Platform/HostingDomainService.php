<?php

declare(strict_types=1);

namespace App\Modules\Platform;

use App\Core\Env;
use App\Core\Tenant;

/**
 * Publica en el alojamiento la dirección propia de cada conjunto cuando no hay un dominio con comodín.
 * En Vercel sobre .vercel.app (APP_TENANT_HOST_SUFFIX), cada {slug}-copropiedad.vercel.app debe agregarse al
 * proyecto; esto lo hace por la API de Vercel al crear un conjunto o al cambiarle el subdominio.
 *
 * Solo actúa con APP_TENANT_HOST_SUFFIX, VERCEL_API_TOKEN y VERCEL_PROJECT_ID (VERCEL_TEAM_ID si el proyecto es de
 * un equipo). Sin ellos no hace nada: con un dominio comodín o en un servidor propio no hace falta.
 */
final class HostingDomainService
{
    private const API_URL = 'https://api.vercel.com';

    public function enabled(): bool
    {
        return Tenant::hostSuffix() !== ''
            && Env::get('VERCEL_API_TOKEN') !== ''
            && preg_match('/^prj_[A-Za-z0-9]+$/D', Env::get('VERCEL_PROJECT_ID')) === 1;
    }

    public function domainFor(string $slug): string
    {
        return strtolower($slug) . Tenant::hostSuffix();
    }

    /**
     * Agrega la dirección del conjunto al proyecto. Idempotente: si ya estaba asignada, cuenta como hecha.
     *
     * @return string|null null si quedó publicada (o no aplica); si no, el motivo, para mostrarlo al Superadmin.
     */
    public function publish(string $slug): ?string
    {
        if (!$this->enabled()) {
            return null;
        }
        $domain = $this->domainFor($slug);
        [$status, $body] = $this->request('POST', '/v10/projects/' . Env::get('VERCEL_PROJECT_ID') . '/domains', ['name' => $domain]);
        $code = (string) ($body['error']['code'] ?? '');
        if ($status >= 200 && $status < 300) {
            return null;
        }
        // 409: la dirección ya existe. Cuenta como hecha solo si es de este proyecto (no de otro proyecto o cuenta).
        if ($status === 409 && $this->assigned($domain)) {
            return null;
        }

        error_log(sprintf('Vercel: no se pudo agregar %s (HTTP %d, %s)', $domain, $status, $code !== '' ? $code : 'sin código'));

        return $status === 0
            ? 'no hubo respuesta de Vercel'
            : sprintf('Vercel respondió %d%s', $status, $code !== '' ? ' (' . $code . ')' : '');
    }

    private function assigned(string $domain): bool
    {
        [$status] = $this->request('GET', '/v9/projects/' . Env::get('VERCEL_PROJECT_ID') . '/domains/' . rawurlencode($domain));

        return $status === 200;
    }

    /** Quita la dirección anterior tras un cambio de subdominio. Si falla solo queda una dirección sin uso (404). */
    public function retire(string $slug): void
    {
        if (!$this->enabled()) {
            return;
        }
        [$status] = $this->request('DELETE', '/v9/projects/' . Env::get('VERCEL_PROJECT_ID') . '/domains/' . rawurlencode($this->domainFor($slug)));
        if ($status >= 300 && $status !== 404) {
            error_log(sprintf('Vercel: no se pudo quitar %s (HTTP %d)', $this->domainFor($slug), $status));
        }
    }

    /** @return array{0: int, 1: array<string, mixed>} código HTTP (0 sin respuesta) y cuerpo decodificado */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $teamId = Env::get('VERCEL_TEAM_ID');
        $url = self::API_URL . $path . (preg_match('/^team_[A-Za-z0-9]+$/D', $teamId) === 1 ? '?teamId=' . $teamId : '');
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . Env::get('VERCEL_API_TOKEN'),
                'Content-Type: application/json',
            ],
        ]);
        if ($payload !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $body = is_string($response) ? json_decode($response, true) : null;

        return [is_string($response) ? $status : 0, is_array($body) ? $body : []];
    }
}
