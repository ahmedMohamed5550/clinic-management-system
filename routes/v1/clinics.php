<?php

use App\Http\Controllers\V1\ClinicController;
use Illuminate\Support\Facades\Route;

// Clinics module. Authentication (auth:api) is applied here, at the module
// route group level — never inside the Controller constructor. The
// Controller registers its per-action permission middleware
// (clinics-list, clinics-show, clinics-create, clinics-update,
// clinics-delete, clinics-bulk-delete).
Route::middleware('auth:api')
    ->controller(ClinicController::class)
    ->prefix('clinics')
    ->group(function () {
        // Static action paths must be defined BEFORE /{uuid} routes,
        // otherwise the parameter swallows them (e.g. DELETE /bulk-delete
        // would match destroy('{uuid}') instead of bulkDelete()).
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::delete('/bulk-delete', 'bulkDelete');
        Route::get('/{uuid}', 'show');
        Route::put('/{uuid}', 'update');
        Route::delete('/{uuid}', 'destroy');
    });
