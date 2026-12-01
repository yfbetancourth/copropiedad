<?php

declare(strict_types=1);

namespace App\Modules\Gatehouse;

use App\Core\Database;
use App\Core\Tenant;
use App\Modules\Auth\UserNotifier;
use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Portería: visitantes que llegan a un inmueble, paquetes recibidos para un inmueble y ocupación de los parqueaderos
 * internos. Los inmuebles y los parqueaderos salen de la conformación del conjunto (property_units): un parqueadero
 * es un inmueble de categoría «Parqueadero», y está ocupado mientras tenga una estadía abierta en parking_stays.
 * Cada llegada de visitante o de paquete se avisa a los residentes del inmueble (campana del portal y correo).
 */
final class GatehouseService
{
    public const PARKING_CATEGORY = 'Parqueadero';
    /** Categorías que no reciben visitas ni paquetes: se excluyen de la lista de destinos. */
    private const NON_DESTINATION_CATEGORIES = ['Parqueadero', 'Bodega', 'Depósito'];
    public const KIND_LABELS = ['resident' => 'Residente', 'visitor' => 'Visitante'];

    public function __construct(private readonly UserNotifier $notifier = new UserNotifier())
    {
    }

    /* ---------------------------------- Inmuebles ---------------------------------- */

    /**
     * Inmuebles que reciben visitas y paquetes (apartamentos, casas, locales, oficinas), en el orden de la conformación.
     *
     * @return array<string, string> id => nombre
     */
    public function destinations(): array
    {
        $statement = Database::connection()->prepare(
            'SELECT id, name, category FROM property_units WHERE tenant_id = ? ORDER BY sort_order, id'
        );
        $statement->execute([Tenant::id()]);
        $units = [];
        foreach ($statement->fetchAll() as $row) {
            if (!in_array((string) $row['category'], self::NON_DESTINATION_CATEGORIES, true)) {
                $units[(string) $row['id']] = (string) $row['name'];
            }
        }

        return $units;
    }

    /**
     * Inmueble del conjunto por su id o por su nombre exacto (el campo con autocompletado envía el nombre; la
     * comparación no distingue mayúsculas ni tildes). Error si no existe o si es de una categoría que no corresponde.
     *
     * @return array{0: string, 1: string} id y nombre
     */
    private function resolveUnit(string $value, bool $parking): array
    {
        $value = trim($value);
        $statement = Database::connection()->prepare(
            'SELECT id, name, category FROM property_units WHERE tenant_id = ? AND ' . (preg_match('/^[a-f0-9]{32}$/D', $value) === 1 ? 'id' : 'name') . ' = ?'
        );
        $statement->execute([Tenant::id(), $value]);
        $unit = $statement->fetch();
        $isParking = is_array($unit) && (string) $unit['category'] === self::PARKING_CATEGORY;
        if ($value === '' || !is_array($unit) || $isParking !== $parking
            || (!$parking && in_array((string) $unit['category'], self::NON_DESTINATION_CATEGORIES, true))
        ) {
            throw new RuntimeException($parking
                ? 'Elige un parqueadero de la lista.'
                : 'Elige el inmueble de la lista: escribe parte del nombre (p. ej. «101») y selecciónalo.');
        }

        return [(string) $unit['id'], (string) $unit['name']];
    }

    /* ---------------------------------- Visitantes ---------------------------------- */

    /**
     * Registra la llegada de un visitante y, si trae vehículo y se eligió parqueadero, su entrada al parqueadero.
     *
     * @param array<string, mixed> $input unit_id, visitor_name, document_number, vehicle_plate, spot_id, notes
     */
    public function registerVisit(int $actorId, array $input): int
    {
        [$unitId, $unitName] = $this->resolveUnit(self::text($input['unit'] ?? ''), false);
        $visitor = self::text($input['visitor_name'] ?? '');
        $document = strtoupper(preg_replace('/[^0-9A-Za-z.\-]/', '', self::text($input['document_number'] ?? '')) ?? '');
        $plate = self::plate(self::text($input['vehicle_plate'] ?? ''));
        $spotId = self::text($input['spot_id'] ?? '');
        $notes = self::text($input['notes'] ?? '');

        if (mb_strlen($visitor, 'UTF-8') < 3 || mb_strlen($visitor, 'UTF-8') > 120) {
            throw new RuntimeException('Escribe el nombre del visitante (entre 3 y 120 caracteres).');
        }
        if (strlen($document) > 30) {
            throw new RuntimeException('El documento admite hasta 30 caracteres.');
        }
        if (mb_strlen($notes, 'UTF-8') > 255) {
            throw new RuntimeException('Las observaciones admiten hasta 255 caracteres.');
        }
        if ($spotId !== '' && $plate === null) {
            throw new RuntimeException('Para asignar un parqueadero escribe la placa del vehículo.');
        }
        $spotName = null;
        if ($spotId !== '') {
            [$spotId, $spotName] = $this->resolveUnit($spotId, true);
        }

        $now = self::now();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO gate_visits (tenant_id, unit_id, unit_name, visitor_name, document_number, vehicle_plate, notes, arrived_at, registered_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([Tenant::id(), $unitId, $unitName, $visitor, $document, $plate, $notes, $now, $actorId]);
            $visitId = (int) $pdo->lastInsertId();
            if ($spotName !== null && $plate !== null) {
                $this->insertStay($pdo, $spotId, $spotName, $plate, 'visitor', $unitId, $unitName, $visitId, $now, $actorId);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw self::friendly($exception);
        }

        $title = 'Tienes visita en portería: ' . $visitor;
        $body = $unitName . ' · llegó a las ' . substr($now, 11, 5)
            . ($plate !== null ? ' · vehículo ' . $plate . ($spotName !== null ? ' en ' . $spotName : '') : '')
            . ($notes !== '' ? ' · ' . $notes : '');
        $this->notifyUnit($unitId, 'visitor_arrived', $title, $body);

        return $visitId;
    }

    /** Registra la salida de un visitante; si dejó el vehículo en un parqueadero, también lo libera. */
    public function closeVisit(int $visitId, int $actorId): void
    {
        $now = self::now();
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare('UPDATE gate_visits SET left_at = ?, closed_by = ? WHERE id = ? AND tenant_id = ? AND left_at IS NULL');
            $update->execute([$now, $actorId, $visitId, Tenant::id()]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('El visitante ya había salido o no existe.');
            }
            $pdo->prepare('UPDATE parking_stays SET left_at = ?, closed_by = ? WHERE tenant_id = ? AND visit_id = ? AND left_at IS NULL')
                ->execute([$now, $actorId, Tenant::id(), $visitId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** Visitantes que siguen en el conjunto, el más reciente primero, con el parqueadero que ocupan. */
    public function openVisits(): array
    {
        $statement = Database::connection()->prepare(
            'SELECT visits.*, stays.spot_name
             FROM gate_visits AS visits
             LEFT JOIN parking_stays AS stays ON stays.tenant_id = visits.tenant_id AND stays.visit_id = visits.id AND stays.left_at IS NULL
             WHERE visits.tenant_id = ? AND visits.left_at IS NULL
             ORDER BY visits.arrived_at DESC'
        );
        $statement->execute([Tenant::id()]);

        return $statement->fetchAll();
    }

    /** Visitantes que ya salieron desde $since (bitácora del día). */
    public function closedVisits(DateTimeImmutable $since, int $limit = 100): array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM gate_visits WHERE tenant_id = ? AND left_at IS NOT NULL AND arrived_at >= ?
             ORDER BY arrived_at DESC LIMIT ' . max(1, min(500, $limit))
        );
        $statement->execute([Tenant::id(), $since->format('Y-m-d H:i:s')]);

        return $statement->fetchAll();
    }

    /* ----------------------------------- Paquetes ----------------------------------- */

    /** @param array<string, mixed> $input unit (nombre o id), carrier, description */
    public function registerPackage(int $actorId, array $input): int
    {
        [$unitId, $unitName] = $this->resolveUnit(self::text($input['unit'] ?? ''), false);
        $carrier = self::text($input['carrier'] ?? '');
        $description = self::text($input['description'] ?? '');
        if (mb_strlen($description, 'UTF-8') < 3 || mb_strlen($description, 'UTF-8') > 160) {
            throw new RuntimeException('Describe el paquete (entre 3 y 160 caracteres): por ejemplo «Caja mediana» o «Sobre».');
        }
        if (mb_strlen($carrier, 'UTF-8') > 80) {
            throw new RuntimeException('La transportadora admite hasta 80 caracteres.');
        }
        $now = self::now();
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO gate_packages (tenant_id, unit_id, unit_name, carrier, description, received_at, received_by) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([Tenant::id(), $unitId, $unitName, $carrier, $description, $now, $actorId]);
        $packageId = (int) $pdo->lastInsertId();

        $this->notifyUnit(
            $unitId,
            'package_arrived',
            'Llegó un paquete para ' . $unitName,
            $description . ($carrier !== '' ? ' · ' . $carrier : '') . ' · recibido a las ' . substr($now, 11, 5) . '. Recógelo en portería.'
        );

        return $packageId;
    }

    public function deliverPackage(int $packageId, string $deliveredTo, int $actorId): void
    {
        $deliveredTo = trim($deliveredTo);
        if (mb_strlen($deliveredTo, 'UTF-8') < 3 || mb_strlen($deliveredTo, 'UTF-8') > 120) {
            throw new RuntimeException('Escribe quién recibe el paquete (entre 3 y 120 caracteres).');
        }
        $update = Database::connection()->prepare(
            'UPDATE gate_packages SET delivered_at = ?, delivered_to = ?, delivered_by = ?
             WHERE id = ? AND tenant_id = ? AND delivered_at IS NULL'
        );
        $update->execute([self::now(), $deliveredTo, $actorId, $packageId, Tenant::id()]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('El paquete ya fue entregado o no existe.');
        }
    }

    /** Paquetes por entregar, el más antiguo primero. */
    public function waitingPackages(): array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM gate_packages WHERE tenant_id = ? AND delivered_at IS NULL ORDER BY received_at'
        );
        $statement->execute([Tenant::id()]);

        return $statement->fetchAll();
    }

    public function deliveredPackages(DateTimeImmutable $since, int $limit = 100): array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM gate_packages WHERE tenant_id = ? AND delivered_at >= ? ORDER BY delivered_at DESC LIMIT ' . max(1, min(500, $limit))
        );
        $statement->execute([Tenant::id(), $since->format('Y-m-d H:i:s')]);

        return $statement->fetchAll();
    }

    public function waitingPackageCount(): int
    {
        try {
            $statement = Database::connection()->prepare('SELECT COUNT(*) FROM gate_packages WHERE tenant_id = ? AND delivered_at IS NULL');
            $statement->execute([Tenant::id()]);

            return (int) $statement->fetchColumn();
        } catch (PDOException) {
            return 0; // Sin la migración 055 no hay portería.
        }
    }

    /* --------------------------------- Parqueaderos --------------------------------- */

    /**
     * Tablero de parqueaderos: cada parqueadero de la conformación con su propietario (si está asignado) y la estadía
     * abierta (si está ocupado), agrupados por el prefijo del nombre («Sótano 1 - Parqueadero 4» → «Sótano 1»).
     *
     * @return array{total: int, occupied: int, free: int, visitors: int, private: int, groups: list<array{name: string, spots: list<array<string, mixed>>}>}
     */
    public function parkingBoard(): array
    {
        $tenantId = Tenant::id();
        $pdo = Database::connection();
        $spots = $pdo->prepare('SELECT id, name FROM property_units WHERE tenant_id = ? AND category = ? ORDER BY sort_order, id');
        $spots->execute([$tenantId, self::PARKING_CATEGORY]);

        $owners = $pdo->prepare(
            "SELECT assignments.unit_id, COALESCE(NULLIF(profiles.full_name, ''), users.username) AS owner
             FROM property_unit_assignments AS assignments
             JOIN property_units AS units ON units.tenant_id = assignments.tenant_id AND units.id = assignments.unit_id
             JOIN admin_users AS users ON users.id = assignments.user_id
             LEFT JOIN resident_profiles AS profiles ON profiles.user_id = users.id
             WHERE assignments.tenant_id = ? AND units.category = ? AND assignments.relation_type = 'propietario'
             ORDER BY owner"
        );
        $owners->execute([$tenantId, self::PARKING_CATEGORY]);
        $ownerBySpot = [];
        foreach ($owners->fetchAll() as $row) {
            $ownerBySpot[(string) $row['unit_id']][] = (string) $row['owner'];
        }

        $stays = $pdo->prepare(
            'SELECT stays.id, stays.spot_id, stays.vehicle_plate, stays.kind, stays.unit_name, stays.entered_at, stays.visit_id,
                    visits.visitor_name
             FROM parking_stays AS stays
             LEFT JOIN gate_visits AS visits ON visits.tenant_id = stays.tenant_id AND visits.id = stays.visit_id
             WHERE stays.tenant_id = ? AND stays.left_at IS NULL'
        );
        $stays->execute([$tenantId]);
        $stayBySpot = [];
        foreach ($stays->fetchAll() as $row) {
            $stayBySpot[(string) $row['spot_id']] = $row;
        }

        $groups = [];
        $summary = ['total' => 0, 'occupied' => 0, 'free' => 0, 'visitors' => 0, 'private' => 0];
        foreach ($spots->fetchAll() as $spot) {
            $id = (string) $spot['id'];
            $name = (string) $spot['name'];
            $separator = strrpos($name, ' - ');
            $group = $separator !== false ? substr($name, 0, $separator) : 'Parqueaderos';
            $label = $separator !== false ? substr($name, $separator + 3) : $name;
            $stay = $stayBySpot[$id] ?? null;
            $owner = $ownerBySpot[$id] ?? [];

            $summary['total']++;
            $summary[$stay !== null ? 'occupied' : 'free']++;
            if ($stay !== null && $stay['kind'] === 'visitor') {
                $summary['visitors']++;
            }
            if ($owner !== []) {
                $summary['private']++;
            }

            $groups[$group][] = [
                'id' => $id,
                'name' => $name,
                'short' => self::shortLabel($label),
                'owner' => implode(', ', $owner),
                'stay' => $stay === null ? null : [
                    'id' => (int) $stay['id'],
                    'plate' => (string) $stay['vehicle_plate'],
                    'kind' => (string) $stay['kind'],
                    'unit' => (string) ($stay['unit_name'] ?? ''),
                    'visitor' => (string) ($stay['visitor_name'] ?? ''),
                    'since' => substr((string) $stay['entered_at'], 11, 5),
                    'date' => substr((string) $stay['entered_at'], 0, 10),
                ],
            ];
        }

        $list = [];
        foreach ($groups as $groupName => $groupSpots) {
            $list[] = ['name' => (string) $groupName, 'spots' => $groupSpots];
        }

        return $summary + ['groups' => $list];
    }

    /** Parqueaderos libres (id => nombre), para elegir al registrar un visitante con vehículo. */
    public function freeSpots(): array
    {
        $free = [];
        foreach ($this->parkingBoard()['groups'] as $group) {
            foreach ($group['spots'] as $spot) {
                if ($spot['stay'] === null) {
                    $free[$spot['id']] = $spot['name'] . ($spot['owner'] !== '' ? ' (de ' . $spot['owner'] . ')' : '');
                }
            }
        }

        return $free;
    }

    /** Entrada de un vehículo a un parqueadero, sin visita asociada (residente o visitante ocasional). */
    public function parkIn(int $actorId, string $spot, string $plate, string $kind, string $unit): void
    {
        [$spotId, $spotName] = $this->resolveUnit($spot, true);
        $normalized = self::plate($plate);
        if ($normalized === null) {
            throw new RuntimeException('Escribe la placa del vehículo: por ejemplo ABC123 (carro) o ABC12D (moto).');
        }
        if (!isset(self::KIND_LABELS[$kind])) {
            throw new RuntimeException('Indica si el vehículo es de un residente o de un visitante.');
        }
        [$unitId, $unitName] = trim($unit) !== '' ? $this->resolveUnit($unit, false) : [null, null];
        try {
            $this->insertStay(Database::connection(), $spotId, $spotName, $normalized, $kind, $unitId, $unitName, null, self::now(), $actorId);
        } catch (Throwable $exception) {
            throw self::friendly($exception);
        }
    }

    /** Salida del vehículo: el parqueadero queda libre. Si era de un visitante registrado, la visita sigue abierta. */
    public function parkOut(int $stayId, int $actorId): void
    {
        $update = Database::connection()->prepare(
            'UPDATE parking_stays SET left_at = ?, closed_by = ? WHERE id = ? AND tenant_id = ? AND left_at IS NULL'
        );
        $update->execute([self::now(), $actorId, $stayId, Tenant::id()]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Ese vehículo ya había salido.');
        }
    }

    private function insertStay(PDO $pdo, string $spotId, string $spotName, string $plate, string $kind, ?string $unitId, ?string $unitName, ?int $visitId, string $now, int $actorId): void
    {
        $pdo->prepare(
            'INSERT INTO parking_stays (tenant_id, spot_id, spot_name, vehicle_plate, kind, unit_id, unit_name, visit_id, entered_at, registered_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([Tenant::id(), $spotId, $spotName, $plate, $kind, $unitId, $unitName, $visitId, $now, $actorId]);
    }

    /* ------------------------------------ Portal ------------------------------------ */

    /** Paquetes y visitas de los inmuebles vinculados a un residente (los últimos 30 días y lo que sigue abierto). */
    public function forResident(int $userId): array
    {
        $units = Database::connection()->prepare('SELECT unit_id FROM property_unit_assignments WHERE tenant_id = ? AND user_id = ?');
        $units->execute([Tenant::id(), $userId]);
        $unitIds = array_map('strval', $units->fetchAll(PDO::FETCH_COLUMN));
        if ($unitIds === []) {
            return ['packages' => [], 'visits' => [], 'has_units' => false];
        }
        $in = implode(',', array_fill(0, count($unitIds), '?'));
        $since = (new DateTimeImmutable('today'))->modify('-30 days')->format('Y-m-d H:i:s');

        $packages = Database::connection()->prepare(
            "SELECT * FROM gate_packages WHERE tenant_id = ? AND unit_id IN ($in) AND (delivered_at IS NULL OR received_at >= ?)
             ORDER BY delivered_at IS NULL DESC, received_at DESC LIMIT 60"
        );
        $packages->execute([Tenant::id(), ...$unitIds, $since]);
        $visits = Database::connection()->prepare(
            "SELECT * FROM gate_visits WHERE tenant_id = ? AND unit_id IN ($in) AND (left_at IS NULL OR arrived_at >= ?)
             ORDER BY left_at IS NULL DESC, arrived_at DESC LIMIT 60"
        );
        $visits->execute([Tenant::id(), ...$unitIds, $since]);

        return ['packages' => $packages->fetchAll(), 'visits' => $visits->fetchAll(), 'has_units' => true];
    }

    /** Paquetes que esperan en portería para los inmuebles del residente (contador del menú del portal). */
    public function waitingPackageCountForResident(int $userId): int
    {
        try {
            $statement = Database::connection()->prepare(
                'SELECT COUNT(*) FROM gate_packages AS packages
                 WHERE packages.tenant_id = ? AND packages.delivered_at IS NULL
                   AND packages.unit_id IN (SELECT unit_id FROM property_unit_assignments WHERE tenant_id = ? AND user_id = ?)'
            );
            $statement->execute([Tenant::id(), Tenant::id(), $userId]);

            return (int) $statement->fetchColumn();
        } catch (PDOException) {
            return 0; // Sin la migración 055 no hay portería.
        }
    }

    /** Al abrir Portería en el portal, sus avisos de la campana quedan leídos. */
    public function markNoticesRead(int $userId): void
    {
        Database::connection()->prepare(
            "UPDATE user_notices SET read_at = CURRENT_TIMESTAMP
             WHERE tenant_id = ? AND user_id = ? AND read_at IS NULL AND kind IN ('visitor_arrived', 'package_arrived')"
        )->execute([Tenant::id(), $userId]);
    }

    /* ------------------------------------ Apoyo ------------------------------------ */

    /**
     * Avisa a las personas vinculadas al inmueble: si alguna vive allí, solo a quienes viven; si no, a todas (p. ej. el
     * propietario de un local). Aviso en la campana del portal y correo, después de responder al navegador.
     */
    private function notifyUnit(string $unitId, string $kind, string $title, string $body): void
    {
        $statement = Database::connection()->prepare(
            'SELECT users.id, users.username, users.email, assignments.resides
             FROM property_unit_assignments AS assignments
             JOIN admin_users AS users ON users.id = assignments.user_id AND users.is_active = 1
             WHERE assignments.tenant_id = ? AND assignments.unit_id = ?'
        );
        $statement->execute([Tenant::id(), $unitId]);
        $people = $statement->fetchAll();
        $residents = array_values(array_filter($people, static fn (array $person): bool => (int) $person['resides'] === 1));
        $recipients = $residents !== [] ? $residents : $people;

        UserNotifier::afterResponse(function () use ($recipients, $kind, $title, $body): void {
            foreach ($recipients as $person) {
                $this->notifier->notice((int) $person['id'], $kind, $title, $body, '/usuario/porteria');
                $this->notifier->mail((string) $person['email'], (string) $person['username'], $title, $title . "\n\n" . $body);
            }
        });
    }

    /** Placa en mayúsculas sin espacios ni guiones (ABC123, ABC12D), o null si viene vacía. */
    public static function plate(string $value): ?string
    {
        $plate = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $value) ?? '');
        if ($plate === '') {
            return null;
        }
        if (preg_match('/^[A-Z0-9]{4,8}$/D', $plate) !== 1) {
            throw new RuntimeException('La placa debe tener entre 4 y 8 letras o números: por ejemplo ABC123 (carro) o ABC12D (moto).');
        }

        return $plate;
    }

    /** «Parqueadero 12» → «12»: en el tablero el número basta; los nombres propios se conservan. */
    private static function shortLabel(string $label): string
    {
        return preg_match('/^Parqueadero\s+(.+)$/iu', $label, $match) === 1 ? $match[1] : $label;
    }

    /** Las llaves únicas de parking_stays explican el choque: parqueadero ocupado o vehículo ya adentro. */
    private static function friendly(Throwable $exception): Throwable
    {
        if ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
            $message = (string) $exception->getMessage();
            if (str_contains($message, 'open_plate')) {
                return new RuntimeException('Ese vehículo ya figura dentro del conjunto: registra primero su salida.', 0, $exception);
            }

            return new RuntimeException('Ese parqueadero acaba de ocuparse. Elige otro.', 0, $exception);
        }

        return $exception;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function now(): string
    {
        return (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
    }
}
