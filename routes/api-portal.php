<?php

use App\Http\Controllers\Api\Portal\PortalController;
use App\Http\Controllers\Api\Portal\PortalTicketController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API du Portail Clients (v1)
|--------------------------------------------------------------------------
|
| Prefixe /api/v1/portal, groupe de middlewares "portal" (voir RouteServiceProvider).
| Contrat : docs/api/portail-clients/openapi.yaml
|
*/

Route::get('ping', [PortalController::class, 'ping'])->name('ping');
Route::get('referentiels', [PortalController::class, 'referentiels'])->name('referentiels');

Route::post('tickets', [PortalTicketController::class, 'store'])->name('tickets.store');
Route::get('tickets/{externalId}', [PortalTicketController::class, 'show'])
    ->where('externalId', '[A-Za-z0-9_.:\-]+')
    ->name('tickets.show');
