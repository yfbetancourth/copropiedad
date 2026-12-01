<?php

declare(strict_types=1);

namespace App\Modules\Gatehouse;

use App\Core\Authorization;
use App\Core\Csv;
use App\Core\Http;
use App\Core\Session;
use App\Core\View;
use DateTimeImmutable;
use RuntimeException;

/** Panel administrativo: Portería (visitantes, paquetes, parqueaderos internos e histórico). */
final class GatehouseController
{
    private const PERMISSION = 'porteria';
    private const FLASH = 'gatehouse_flash';

    public function __construct(
        private readonly GatehouseService $service = new GatehouseService(),
        private readonly GatehouseHistory $history = new GatehouseHistory()
    ) {
    }

    /* ---------------------------------- Visitantes ---------------------------------- */

    public function visitors(): void
    {
        $actor = $this->require('read');
        $this->render('visitors', 'Portería · Visitantes', $actor, [
            'destinations' => $this->service->destinations(),
            'freeSpots' => $this->service->freeSpots(),
            'openVisits' => $this->service->openVisits(),
            'closedVisits' => $this->service->closedVisits(new DateTimeImmutable('today')),
        ]);
    }

    public function registerVisit(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->registerVisit((int) $actor['id'], $_POST);
            Http::flash(self::FLASH, 'success', 'Visitante registrado. Avisamos a los residentes del inmueble en el portal y por correo.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria');
    }

    public function closeVisit(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->closeVisit(Http::id($_POST['visit_id'] ?? null), (int) $actor['id']);
            Http::flash(self::FLASH, 'success', 'Salida registrada.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria');
    }

    /* ----------------------------------- Paquetes ----------------------------------- */

    public function packages(): void
    {
        $actor = $this->require('read');
        $this->render('packages', 'Portería · Paquetes', $actor, [
            'destinations' => $this->service->destinations(),
            'waiting' => $this->service->waitingPackages(),
            'delivered' => $this->service->deliveredPackages((new DateTimeImmutable('today'))->modify('-6 days')),
        ]);
    }

    public function registerPackage(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->registerPackage((int) $actor['id'], $_POST);
            Http::flash(self::FLASH, 'success', 'Paquete registrado. Avisamos a los residentes del inmueble en el portal y por correo.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria/paquetes');
    }

    public function deliverPackage(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->deliverPackage(Http::id($_POST['package_id'] ?? null), Http::string($_POST['delivered_to'] ?? null), (int) $actor['id']);
            Http::flash(self::FLASH, 'success', 'Entrega registrada.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria/paquetes');
    }

    /* --------------------------------- Parqueaderos --------------------------------- */

    public function parking(): void
    {
        $actor = $this->require('read');
        $this->render('parking', 'Portería · Parqueaderos', $actor, [
            'board' => $this->service->parkingBoard(),
            'destinations' => $this->service->destinations(),
        ]);
    }

    /** Estado del tablero en JSON, para que la pantalla se actualice sola sin recargar. */
    public function parkingState(): void
    {
        $this->require('read');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($this->service->parkingBoard(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function parkIn(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->parkIn(
                (int) $actor['id'],
                Http::string($_POST['spot_id'] ?? null),
                Http::string($_POST['vehicle_plate'] ?? null),
                Http::string($_POST['kind'] ?? null),
                Http::string($_POST['unit'] ?? null)
            );
            Http::flash(self::FLASH, 'success', 'Entrada registrada: el parqueadero quedó ocupado.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria/parqueaderos');
    }

    public function parkOut(): void
    {
        $actor = $this->require('write');
        Http::requireCsrf();
        try {
            $this->service->parkOut(Http::id($_POST['stay_id'] ?? null), (int) $actor['id']);
            Http::flash(self::FLASH, 'success', 'Salida registrada: el parqueadero quedó libre.');
        } catch (RuntimeException $exception) {
            Http::flash(self::FLASH, 'error', $exception->getMessage());
        }
        Http::redirect('/porteria/parqueaderos');
    }

    /* ----------------------------------- Histórico ----------------------------------- */

    public function history(): void
    {
        $actor = $this->require('read');
        $filters = GatehouseHistory::filters($_GET);
        header('Cache-Control: no-store, private');
        $this->render('history', 'Portería · Histórico', $actor, [
            'filters' => $filters,
            'result' => $this->history->search($filters, Http::id($_GET['pagina'] ?? null)),
        ]);
    }

    public function exportHistory(): void
    {
        $this->require('read');
        $filters = GatehouseHistory::filters($_GET);
        Csv::send('porteria-' . $filters['tipo'] . '-' . date('Ymd-His') . '.csv', $this->history->csvRows($filters));
    }

    /* ------------------------------------ Apoyo ------------------------------------ */

    private function require(string $level): array
    {
        $actor = Authorization::requirePermission(self::PERMISSION, $level);
        if ($actor === null) {
            exit;
        }

        return $actor;
    }

    /** Toda pantalla de Portería muestra el resumen: visitantes dentro, paquetes por entregar y parqueaderos libres. */
    private function render(string $template, string $title, array $actor, array $data): void
    {
        Session::start();
        $board = $data['board'] ?? $this->service->parkingBoard();
        View::renderAdmin('Gatehouse/' . $template, $data + [
            'title' => $title,
            'csrfToken' => Session::csrfToken(),
            'flash' => Http::pullFlash(self::FLASH),
            'canWrite' => Authorization::hasPermission($actor, self::PERMISSION, 2),
            'stats' => [
                'inside' => count($data['openVisits'] ?? $this->service->openVisits()),
                'packages' => $this->service->waitingPackageCount(),
                'parkingFree' => $board['free'],
                'parkingTotal' => $board['total'],
            ],
        ]);
    }
}
