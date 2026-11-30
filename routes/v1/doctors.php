<?php

use App\Http\Controllers\V1\DoctorController;
use Illuminate\Support\Facades\Route;

// Doctors module. Authentication (auth:api) is applied here, at the module
// route group level — never inside the Controller constructor. The
// Controller registers its per-action permission middleware
// (doctors-list, doctors-show, doctors-create, doctors-update,
// doctors-delete, doctors-bulk-delete).
Route::middleware('auth:api')
    ->controller(DoctorController::class)
    ->prefix('doctors')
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
