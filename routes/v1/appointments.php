<?php

use App\Http\Controllers\V1\AppointmentController;
use Illuminate\Support\Facades\Route;

// Appointments module. Authentication (auth:api) is applied here, at the
// module route group level — never inside the Controller constructor. The
// Controller registers its per-action permission middleware
// (appointments-list, appointments-show, appointments-create,
// appointments-update, appointments-delete, appointments-bulk-delete).
Route::middleware('auth:api')
    ->controller(AppointmentController::class)
    ->prefix('appointments')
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
