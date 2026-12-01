<?php

use App\Http\Controllers\Cotizador\AfsQuotationCollectionController;
use App\Http\Controllers\Cotizador\CotizadoresController;
use App\Http\Controllers\Cotizador\CredivehiculoController;
use App\Http\Controllers\Cotizador\CredivehiculoHistoryController;
use App\Http\Controllers\General\AgencyOrganizationController;
use App\Http\Controllers\General\AgencyProductGoalController;
use App\Http\Controllers\Promotoria\AgencyVisitController;
use App\Http\Controllers\PublicLandingController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', PublicLandingController::class)->name('home');

Route::get('/dashboard', fn () => Inertia::render('Afs/Home'))
    ->middleware('auth')
    ->name('dashboard');

if (config('template.design_system_catalog.enabled')) {
    Route::get('/design-system/catalog', fn () => Inertia::render('DesignSystem/Catalog'))
        ->middleware('auth')
        ->name('design-system.catalog');
}

Route::middleware(['auth', 'permission:'.config('cotizador.permission', 'cotizador.view')])
    ->prefix('cotizadores')
    ->name('cotizadores.')
    ->group(function (): void {
        Route::get('/', [CotizadoresController::class, 'index'])->name('index');
        Route::get('/cobros', [AfsQuotationCollectionController::class, 'index'])->name('afs-collections.index');
        Route::post('/cobros/generate', [AfsQuotationCollectionController::class, 'generate'])->name('afs-collections.generate');
        Route::get('/cobros/{paymentFile:public_id}/download', [AfsQuotationCollectionController::class, 'download'])->name('afs-collections.download');
        Route::get('/cobros/{paymentFile:public_id}/response/download', [AfsQuotationCollectionController::class, 'downloadResponse'])->name('afs-collections.response.download');
        Route::post('/cobros/{paymentFile:public_id}/response', [AfsQuotationCollectionController::class, 'processResponse'])->name('afs-collections.response');

        Route::redirect('/credivehiculos/historial', '/cotizador/historial', 301);

        Route::get('/credivehiculos/clientes/{identification}', [CredivehiculoController::class, 'lookupClient'])->name('credivehiculos.clients.lookup');
        Route::get('/credivehiculos/vehiculos/chasis', [CredivehiculoController::class, 'lookupChassis'])->name('credivehiculos.vehicles.chassis.lookup');
        Route::get('/credivehiculos/catalogos/paises/{country}/provincias', [CredivehiculoController::class, 'provinces'])->name('credivehiculos.catalogs.provinces');
        Route::get('/credivehiculos/catalogos/provincias/{province}/ciudades', [CredivehiculoController::class, 'cities'])->name('credivehiculos.catalogs.cities');
        Route::get('/credivehiculos/catalogos/vehiculos/marcas/{brand}/modelos', [CredivehiculoController::class, 'vehicleModels'])->name('credivehiculos.catalogs.vehicle-models');
    });

Route::middleware(['auth', 'permission:'.config('cotizador.permission', 'cotizador.view')])
    ->prefix('cotizador/historial')
    ->name('cotizadores.history.')
    ->group(function (): void {
        Route::get('/', [CredivehiculoHistoryController::class, 'index'])->name('index');
        Route::patch('/{quotation}/cancel', [CredivehiculoHistoryController::class, 'cancel'])->name('cancel');
        Route::delete('/{quotation}', [CredivehiculoHistoryController::class, 'destroy'])->name('destroy');
        Route::get('/{quotation}/activity', [CredivehiculoHistoryController::class, 'activity'])->name('activity');
        Route::get('/{quotation}/attachments', [CredivehiculoHistoryController::class, 'attachments'])->name('attachments');
        Route::post('/{quotation}/sise/reenviar', [CredivehiculoHistoryController::class, 'resendToSise'])->name('sise.resend');
    });

Route::middleware(['auth', 'permission:'.config('cotizador.permission', 'cotizador.view')])
    ->prefix('cotizador/{product:identifier}')
    ->name('cotizadores.product.')
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [CredivehiculoController::class, 'index'])->name('index');
        Route::post('/', [CredivehiculoController::class, 'store'])->name('store');
        Route::get('/{quotation}/edit', [CredivehiculoController::class, 'edit'])->name('edit');
        Route::put('/{quotation}', [CredivehiculoController::class, 'update'])->name('update');
        Route::put('/{quotation}/plan', [CredivehiculoController::class, 'updatePlan'])->name('plan.update');
        Route::put('/{quotation}/vehiculo', [CredivehiculoController::class, 'updateVehicle'])->name('vehicle.update');
        Route::post('/{quotation}/vehiculo/amortizacion', [CredivehiculoController::class, 'previewAmortization'])->name('vehicle.amortization.preview');
        Route::post('/{quotation}/documentos/{document}/generar', [CredivehiculoController::class, 'generateDocument'])->name('documents.generate');
        Route::get('/{quotation}/vehiculo/amortizacion/cuotas-mensuales/pdf', [CredivehiculoController::class, 'downloadMonthlyAmortizationPdf'])->name('vehicle.amortization.monthly.pdf');
        Route::post('/{quotation}/sise', [CredivehiculoController::class, 'sendToSise'])->name('sise.send');
        Route::get('/{quotation}/archivos/{file}', [CredivehiculoController::class, 'showAttachment'])->name('files.view');
    });

Route::middleware('auth')
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('regional-agencies', [AgencyOrganizationController::class, 'index'])
            ->middleware('permission:admin.admin|promotoria.agencies')
            ->name('regional-agencies.index');

        Route::middleware('permission:admin.admin')->group(function (): void {
            Route::post('regional-agencies/agencies', [AgencyOrganizationController::class, 'storeAgency'])->name('regional-agencies.agencies.store');
            Route::put('regional-agencies/agencies/{agency}', [AgencyOrganizationController::class, 'updateAgency'])->name('regional-agencies.agencies.update');
            Route::delete('regional-agencies/agencies/{agency}', [AgencyOrganizationController::class, 'destroyAgency'])->name('regional-agencies.agencies.destroy');
            Route::post('regional-agencies/executives', [AgencyOrganizationController::class, 'storeExecutive'])->name('regional-agencies.executives.store');
            Route::put('regional-agencies/executives/{executive}', [AgencyOrganizationController::class, 'updateExecutive'])->name('regional-agencies.executives.update');
            Route::post('regional-agencies/executives/{executive}/agency', [AgencyOrganizationController::class, 'moveExecutive'])->name('regional-agencies.executives.move-agency');
            Route::get('regional-agencies/executives/{executive}/history', [AgencyOrganizationController::class, 'executiveHistory'])->name('regional-agencies.executives.history');
            Route::delete('regional-agencies/assignments/{assignment}', [AgencyOrganizationController::class, 'destroyAssignment'])->name('regional-agencies.assignments.destroy');
        });

        Route::middleware('permission:admin.admin|promotoria.agencies')->prefix('regional-agencies')->name('regional-agencies.')->group(function (): void {
            Route::post('agencies/{agency}/product-goals', [AgencyProductGoalController::class, 'store'])->name('product-goals.store');
            Route::put('agencies/{agency}/product-goals/{version}', [AgencyProductGoalController::class, 'update'])->name('product-goals.update');
            Route::delete('agencies/{agency}/product-goals/{version}', [AgencyProductGoalController::class, 'destroy'])->name('product-goals.destroy');
        });
    });

Route::middleware('auth')
    ->prefix('promotoria')
    ->name('promotoria.')
    ->group(function (): void {
        Route::middleware('permission:promotoria.calendar.view')->group(function (): void {
            Route::get('visitas-agencias', [AgencyVisitController::class, 'index'])->name('agency-visits.index');
            Route::get('visitas-agencias/exportar', [AgencyVisitController::class, 'export'])->name('agency-visits.export');
        });

        Route::middleware('permission:promotoria.calendar.edit')->group(function (): void {
            Route::post('visitas-agencias', [AgencyVisitController::class, 'store'])->name('agency-visits.store');
            Route::patch('visitas-agencias/{agencyVisit}', [AgencyVisitController::class, 'update'])->name('agency-visits.update');
            Route::patch('visitas-agencias/{agencyVisit}/justificar', [AgencyVisitController::class, 'justify'])->name('agency-visits.justify');
            Route::delete('visitas-agencias/{agencyVisit}', [AgencyVisitController::class, 'destroy'])->name('agency-visits.destroy');
        });

        Route::middleware('permission:promotoria.carga')->group(function (): void {
            Route::get('visitas-agencias/carga', [AgencyVisitController::class, 'importPage'])->name('agency-visits.import.index');
            Route::get('visitas-agencias/plantilla', [AgencyVisitController::class, 'downloadTemplate'])->name('agency-visits.import.template');
            Route::post('visitas-agencias/carga', [AgencyVisitController::class, 'processImport'])->name('agency-visits.import.store');
        });
    });

require __DIR__.'/auth.php';
