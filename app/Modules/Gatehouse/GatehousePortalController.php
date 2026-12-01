<?php

declare(strict_types=1);

namespace App\Modules\Gatehouse;

use App\Core\Authorization;
use App\Core\ModuleCatalog;
use App\Core\Session;
use App\Core\View;
use App\Modules\Auth\PortalNotificationService;

/** Portal del residente: paquetes por recoger y visitas anunciadas en portería para sus inmuebles. */
final class GatehousePortalController
{
    public function __construct(private readonly GatehouseService $service = new GatehouseService())
    {
    }

    public function index(): void
    {
        $user = Authorization::requireResident();
        ModuleCatalog::requireEnabled('porteria');
        Session::start();
        $this->service->markNoticesRead((int) $user['id']);
        View::renderPortal('Gatehouse/index', [
            'title' => 'Portería',
            'user' => $user,
            'gatehouse' => $this->service->forResident((int) $user['id']),
            'notifications' => (new PortalNotificationService())->unreadForUser((int) $user['id']),
            'csrfToken' => Session::csrfToken(),
        ]);
    }
}
