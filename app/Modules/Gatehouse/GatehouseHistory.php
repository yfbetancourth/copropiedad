<?php

declare(strict_types=1);

namespace App\Modules\Gatehouse;

use App\Core\Database;
use App\Core\Tenant;
use DateTimeImmutable;
use Generator;
use PDOStatement;

/**
 * Histórico de Portería: todas las visitas, los paquetes y las estadías en parqueaderos del conjunto, abiertas o
 * cerradas, con quién registró cada movimiento. Solo consulta: no modifica ningún registro.
 */
final class GatehouseHistory
{
    public const TYPE_LABELS = ['visitantes' => 'Visitantes', 'paquetes' => 'Paquetes', 'parqueaderos' => 'Parqueaderos'];
    /** Nombre de cada estado según el tipo de registro. */
    public const STATUS_LABELS = [
        'visitantes' => ['abiertos' => 'Dentro del conjunto', 'cerrados' => 'Ya salieron'],
        'paquetes' => ['abiertos' => 'Por entregar', 'cerrados' => 'Entregados'],
        'parqueaderos' => ['abiertos' => 'Ocupando parqueadero', 'cerrados' => 'Ya salieron'],
    ];
    private const DEFAULT_DAYS = 30;
    private const PAGE_SIZE = 50;

    /**
     * Consulta de cada tipo (texto fijo, sin entrada del usuario). «search» son las columnas donde se busca el texto;
     * «plate», la de la placa, que se compara aparte porque es ASCII y se guarda sin espacios ni guiones.
     */
    private const QUERIES = [
        'visitantes' => [
            'select' => 'records.id, records.unit_name, records.visitor_name, records.document_number, records.vehicle_plate,
                         records.notes, records.arrived_at AS started_at, records.left_at AS ended_at, stays.spot_name',
            'from' => 'gate_visits AS records
                       LEFT JOIN parking_stays AS stays ON stays.tenant_id = records.tenant_id AND stays.visit_id = records.id',
            'started' => 'records.arrived_at',
            'ended' => 'records.left_at',
            'openedBy' => 'records.registered_by',
            'closedBy' => 'records.closed_by',
            'search' => ['records.visitor_name', 'records.document_number', 'records.unit_name', 'records.notes'],
            'plate' => 'records.vehicle_plate',
        ],
        'paquetes' => [
            'select' => 'records.id, records.unit_name, records.carrier, records.description, records.delivered_to,
                         records.received_at AS started_at, records.delivered_at AS ended_at',
            'from' => 'gate_packages AS records',
            'started' => 'records.received_at',
            'ended' => 'records.delivered_at',
            'openedBy' => 'records.received_by',
            'closedBy' => 'records.delivered_by',
            'search' => ['records.unit_name', 'records.description', 'records.carrier', 'records.delivered_to'],
            'plate' => null,
        ],
        'parqueaderos' => [
            'select' => 'records.id, records.spot_name, records.vehicle_plate, records.kind, records.unit_name,
                         visits.visitor_name, records.entered_at AS started_at, records.left_at AS ended_at',
            'from' => 'parking_stays AS records
                       LEFT JOIN gate_visits AS visits ON visits.tenant_id = records.tenant_id AND visits.id = records.visit_id',
            'started' => 'records.entered_at',
            'ended' => 'records.left_at',
            'openedBy' => 'records.registered_by',
            'closedBy' => 'records.closed_by',
            'search' => ['records.spot_name', 'records.unit_name', 'visits.visitor_name'],
            'plate' => 'records.vehicle_plate',
        ],
    ];

    /**
     * Filtros válidos a partir de la URL. Sin fechas en la URL se muestran los últimos 30 días; una fecha enviada
     * vacía significa «sin límite», para poder consultar todo el histórico.
     *
     * @param array<string, mixed> $source
     * @return array{tipo: string, desde: string, hasta: string, estado: string, q: string}
     */
    public static function filters(array $source): array
    {
        $type = self::text($source['tipo'] ?? '');
        $type = isset(self::TYPE_LABELS[$type]) ? $type : 'visitantes';
        $today = new DateTimeImmutable('today');
        $from = array_key_exists('desde', $source)
            ? self::date($source['desde'])
            : $today->modify('-' . (self::DEFAULT_DAYS - 1) . ' days')->format('Y-m-d');
        $to = array_key_exists('hasta', $source) ? self::date($source['hasta']) : $today->format('Y-m-d');
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $status = self::text($source['estado'] ?? '');

        return [
            'tipo' => $type,
            'desde' => $from,
            'hasta' => $to,
            'estado' => isset(self::STATUS_LABELS[$type][$status]) ? $status : 'todos',
            'q' => mb_substr(self::text($source['q'] ?? ''), 0, 100, 'UTF-8'),
        ];
    }

    /**
     * @param array{tipo: string, desde: string, hasta: string, estado: string, q: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function search(array $filters, int $page): array
    {
        [$where, $parameters] = $this->where($filters);
        $count = Database::connection()->prepare(
            'SELECT COUNT(*) FROM ' . self::QUERIES[$filters['tipo']]['from'] . ' WHERE ' . $where
        );
        $count->execute($parameters);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $rows = $this->select($filters, ' LIMIT ' . self::PAGE_SIZE . ' OFFSET ' . (($page - 1) * self::PAGE_SIZE))->fetchAll();

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Filas del CSV con todos los registros que cumplen los filtros (sin paginar); la primera es el encabezado.
     *
     * @param array{tipo: string, desde: string, hasta: string, estado: string, q: string} $filters
     * @return Generator<int, list<mixed>>
     */
    public function csvRows(array $filters): Generator
    {
        $type = $filters['tipo'];
        yield match ($type) {
            'paquetes' => ['Recibido', 'Entregado', 'Inmueble', 'Paquete', 'Transportadora', 'Recibió', 'Estado', 'Tiempo en portería', 'Registró recepción', 'Registró entrega'],
            'parqueaderos' => ['Entrada', 'Salida', 'Parqueadero', 'Placa', 'Vehículo de', 'Visitante', 'Inmueble', 'Estado', 'Permanencia', 'Registró entrada', 'Registró salida'],
            default => ['Llegada', 'Salida', 'Visitante', 'Documento', 'Inmueble', 'Placa', 'Parqueadero', 'Observaciones', 'Estado', 'Permanencia', 'Registró llegada', 'Registró salida'],
        };
        $statement = $this->select($filters);
        while (($row = $statement->fetch()) !== false) {
            $details = match ($type) {
                'paquetes' => [$row['unit_name'], $row['description'], $row['carrier'], $row['delivered_to']],
                'parqueaderos' => [
                    $row['spot_name'], $row['vehicle_plate'], GatehouseService::KIND_LABELS[$row['kind']] ?? $row['kind'],
                    $row['visitor_name'], $row['unit_name'],
                ],
                default => [
                    $row['visitor_name'], $row['document_number'], $row['unit_name'], $row['vehicle_plate'],
                    $row['spot_name'], $row['notes'],
                ],
            };
            yield [
                self::dateTime($row['started_at']),
                self::dateTime($row['ended_at']),
                ...$details,
                self::STATUS_LABELS[$type][$row['ended_at'] === null ? 'abiertos' : 'cerrados'],
                self::duration((string) $row['started_at'], $row['ended_at']),
                $row['opened_by_name'],
                $row['closed_by_name'],
            ];
        }
    }

    /** «25 min», «2 h 10 min» o «3 d 4 h»; si sigue abierto, el tiempo transcurrido hasta ahora. */
    public static function duration(string $start, ?string $end): string
    {
        $until = new DateTimeImmutable($end ?? 'now');
        $minutes = max(0, intdiv($until->getTimestamp() - (new DateTimeImmutable($start))->getTimestamp(), 60));
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        [$major, $majorUnit, $minor, $minorUnit] = $minutes < 1440
            ? [intdiv($minutes, 60), 'h', $minutes % 60, 'min']
            : [intdiv($minutes, 1440), 'd', intdiv($minutes % 1440, 60), 'h'];

        return $major . ' ' . $majorUnit . ($minor > 0 ? ' ' . $minor . ' ' . $minorUnit : '');
    }

    /** dd/mm/aaaa HH:mm (24 horas), o vacío. */
    public static function dateTime(?string $value): string
    {
        return $value === null || $value === '' ? '' : (new DateTimeImmutable($value))->format('d/m/Y H:i');
    }

    /** @param array{tipo: string, desde: string, hasta: string, estado: string, q: string} $filters */
    private function select(array $filters, string $limit = ''): PDOStatement
    {
        $query = self::QUERIES[$filters['tipo']];
        [$where, $parameters] = $this->where($filters);
        $statement = Database::connection()->prepare(
            'SELECT ' . $query['select'] . ', opener.username AS opened_by_name, closer.username AS closed_by_name
             FROM ' . $query['from'] . '
             LEFT JOIN admin_users AS opener ON opener.id = ' . $query['openedBy'] . '
             LEFT JOIN admin_users AS closer ON closer.id = ' . $query['closedBy'] . '
             WHERE ' . $where . '
             ORDER BY ' . $query['started'] . ' DESC, records.id DESC' . $limit
        );
        $statement->execute($parameters);

        return $statement;
    }

    /**
     * @param array{tipo: string, desde: string, hasta: string, estado: string, q: string} $filters
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(array $filters): array
    {
        $query = self::QUERIES[$filters['tipo']];
        $where = ['records.tenant_id = ?'];
        $parameters = [Tenant::id()];
        if ($filters['desde'] !== '') {
            $where[] = $query['started'] . ' >= ?';
            $parameters[] = $filters['desde'] . ' 00:00:00';
        }
        if ($filters['hasta'] !== '') {
            $where[] = $query['started'] . ' < ?';
            $parameters[] = (new DateTimeImmutable($filters['hasta']))->modify('+1 day')->format('Y-m-d H:i:s');
        }
        if ($filters['estado'] !== 'todos') {
            $where[] = $query['ended'] . ($filters['estado'] === 'abiertos' ? ' IS NULL' : ' IS NOT NULL');
        }
        if ($filters['q'] !== '') {
            $matches = [];
            foreach ($query['search'] as $column) {
                $matches[] = $column . ' LIKE ?';
                $parameters[] = '%' . addcslashes($filters['q'], '\\%_') . '%';
            }
            // «abc-123» encuentra ABC123; solo si lo escrito parece una placa, para no comparar un texto recortado.
            $plate = strtoupper(preg_replace('/[\s\-]/', '', $filters['q']) ?? '');
            if ($query['plate'] !== null && preg_match('/^[A-Z0-9]{2,8}$/D', $plate) === 1) {
                $matches[] = $query['plate'] . ' LIKE ?';
                $parameters[] = '%' . $plate . '%';
            }
            $where[] = '(' . implode(' OR ', $matches) . ')';
        }

        return [implode(' AND ', $where), $parameters];
    }

    /** Fecha Y-m-d real (2026-02-30 no lo es), o vacío. */
    private static function date(mixed $value): string
    {
        $value = self::text($value);
        if (preg_match('/^[12]\d{3}-\d{2}-\d{2}$/D', $value) !== 1) {
            return '';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    }
}
