<?php

use App\Http\Controllers\Api\ExecutiveLookupController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\MarcacionController;
use App\Http\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Endosos\OdooContractController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
Route::get('/executive-by-cedula/{cedula}', ExecutiveLookupController::class)->name('api.executive.lookup');

Route::post('/login', [AuthController::class, 'login']);

// Route::group(['middleware' => ['auth:sanctum']], function () {
Route::middleware('auth:sanctum')->group( function () {
    Route::post('/marcaciones', [MarcacionController::class, 'marcaciones']);
});

Route::post('/reclamos', [FormController::class, 'storeReclamo'])->name('api.reclamos.store');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/endoso/contract', [OdooContractController::class, 'store'])->name('endosos.contract.store');
    Route::get('/endoso/contract/{codigoExterno}', [OdooContractController::class, 'show'])->name('endosos.contract.show');
});
