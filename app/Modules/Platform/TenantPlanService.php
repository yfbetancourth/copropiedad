<?php

declare(strict_types=1);

namespace App\Modules\Platform;

use App\Core\Database;
use DateTimeImmutable;
use RuntimeException;

/**
 * Periodos de uso de cada conjunto: prueba de 30, 60 o 90 días, mensual, anual o sin vencimiento. Solo lo usa el
 * Superadmin. El vencimiento se aplica en Tenant::isActive(): al pasar access_until el conjunto queda suspendido.
 */
final class TenantPlanService
{
    /** Opciones que ofrece la consola: clave del formulario => plan y duración. */
    public const OPTIONS = [
        'trial_30' => ['plan' => 'trial', 'days' => 30, 'months' => null, 'label' => 'Prueba de 30 días'],
        'trial_60' => ['plan' => 'trial', 'days' => 60, 'months' => null, 'label' => 'Prueba de 60 días'],
        'trial_90' => ['plan' => 'trial', 'days' => 90, 'months' => null, 'label' => 'Prueba de 90 días'],
        'monthly' => ['plan' => 'monthly', 'days' => null, 'months' => 1, 'label' => 'Mensual (1 mes)'],
        'annual' => ['plan' => 'annual', 'days' => null, 'months' => 12, 'label' => 'Anual (12 meses)'],
        'unlimited' => ['plan' => 'unlimited', 'days' => null, 'months' => null, 'label' => 'Sin vencimiento'],
    ];

    public const PLAN_LABELS = [
        'trial' => 'Prueba',
        'monthly' => 'Mensual',
        'annual' => 'Anual',
        'unlimited' => 'Sin vencimiento',
    ];

    /** Días antes del vencimiento en que el conjunto y la consola muestran el aviso. */
    public const WARNING_DAYS = 7;

    /**
     * Asigna un periodo. La prueba empieza hoy y reemplaza el periodo actual. Mensual y anual empiezan hoy o, si el
     * conjunto ya tiene un periodo pagado vigente, el día siguiente a su vencimiento (renovar no recorta días).
     * Asignar un periodo reactiva el conjunto si estaba suspendido.
     *
     * Si ya hay una transacción abierta (al crear el conjunto) se usa esa; si no, se abre una.
     *
     * @return array{plan: string, starts_on: string, ends_on: ?string}
     */
    public function assign(int $tenantId, string $option, ?int $actorId, ?DateTimeImmutable $today = null): array
    {
        $choice = self::OPTIONS[$option] ?? null;
        if ($choice === null) {
            throw new RuntimeException('Selecciona un periodo de uso válido.');
        }
        $pdo = Database::connection();
        $current = $pdo->prepare('SELECT plan, access_until FROM tenants WHERE id = ? FOR UPDATE');
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $current->execute([$tenantId]);
            $row = $current->fetch();
            if (!is_array($row)) {
                throw new RuntimeException('El conjunto no existe.');
            }
            $period = self::period($choice, (string) $row['plan'], $row['access_until'] !== null ? (string) $row['access_until'] : null, $today);

            $pdo->prepare("UPDATE tenants SET plan = ?, access_until = ?, status = 'active' WHERE id = ?")
                ->execute([$choice['plan'], $period['ends_on'], $tenantId]);
            $pdo->prepare(
                'INSERT INTO tenant_plan_periods (tenant_id, plan, length_days, length_months, starts_on, ends_on, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([$tenantId, $choice['plan'], $choice['days'], $choice['months'], $period['starts_on'], $period['ends_on'], $actorId]);

            if ($ownTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return ['plan' => $choice['plan']] + $period;
    }

    /**
     * Fechas del periodo (inclusive). Sin E/S, para poder probarlo.
     *
     * @param array{plan: string, days: ?int, months: ?int} $choice
     * @return array{starts_on: string, ends_on: ?string}
     */
    public static function period(array $choice, string $currentPlan, ?string $currentUntil, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        if ($choice['plan'] === 'unlimited') {
            return ['starts_on' => $today->format('Y-m-d'), 'ends_on' => null];
        }

        $start = $today;
        $paidRenewal = in_array($choice['plan'], ['monthly', 'annual'], true)
            && in_array($currentPlan, ['monthly', 'annual'], true)
            && $currentUntil !== null && $currentUntil >= $today->format('Y-m-d');
        if ($paidRenewal) {
            $start = (new DateTimeImmutable($currentUntil))->modify('+1 day');
        }

        if ($choice['days'] !== null) {
            $end = $start->modify('+' . ($choice['days'] - 1) . ' days');
        } else {
            // Mismo día del mes siguiente, menos uno. Si ese mes no tiene el día (31 de enero → febrero), el periodo
            // llega hasta el último día de ese mes.
            $sameDay = self::addMonths($start, (int) $choice['months']);
            $end = (int) $sameDay->format('j') < (int) $start->format('j') ? $sameDay : $sameDay->modify('-1 day');
        }

        return ['starts_on' => $start->format('Y-m-d'), 'ends_on' => $end->format('Y-m-d')];
    }

    /** Suma meses sin desbordar: del 31 de enero, un mes es el 28 (o 29) de febrero, no el 3 de marzo. */
    private static function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $firstOfTarget = $date->modify('first day of this month')->modify('+' . $months . ' months');
        $day = min((int) $date->format('j'), (int) $firstOfTarget->format('t'));

        return $firstOfTarget->setDate((int) $firstOfTarget->format('Y'), (int) $firstOfTarget->format('n'), $day);
    }

    /** @return list<array<string, mixed>> Asignaciones del conjunto, la más reciente primero. */
    public function history(int $tenantId, int $limit = 20): array
    {
        $statement = Database::connection()->prepare(
            'SELECT periods.plan, periods.length_days, periods.length_months, periods.starts_on, periods.ends_on,
                    periods.created_at, users.username AS creator_name
             FROM tenant_plan_periods AS periods
             LEFT JOIN admin_users AS users ON users.id = periods.created_by
             WHERE periods.tenant_id = ?
             ORDER BY periods.created_at DESC, periods.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll();
    }

    /**
     * Estado efectivo de un conjunto: 'suspended' (suspendido a mano), 'expired' (venció su periodo) o 'active'.
     *
     * @param array{status: string, access_until: ?string} $tenant
     */
    public static function state(array $tenant, ?DateTimeImmutable $today = null): string
    {
        if ($tenant['status'] !== 'active') {
            return 'suspended';
        }
        $daysLeft = self::daysLeft($tenant['access_until'] ?? null, $today);

        return $daysLeft !== null && $daysLeft < 0 ? 'expired' : 'active';
    }

    /** Días que quedan (0 = vence hoy, negativo = vencido); null sin vencimiento. */
    public static function daysLeft(?string $accessUntil, ?DateTimeImmutable $today = null): ?int
    {
        if ($accessUntil === null || $accessUntil === '') {
            return null;
        }
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $until = new DateTimeImmutable(substr($accessUntil, 0, 10));

        return (int) $today->diff($until)->format('%r%a');
    }

    public static function formatDate(?string $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return (new DateTimeImmutable(substr($date, 0, 10)))->format('d/m/Y');
    }
}
