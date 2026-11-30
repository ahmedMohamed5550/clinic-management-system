<?php

/*
|--------------------------------------------------------------------------
| Role and Permission Management Module Routes
|--------------------------------------------------------------------------
|
| Mandatory Role and Permission Management module (references/architecture.md,
| Role and Permission Management Module). Authentication middleware is
| applied here at the module route group level — never inside the Controller
| constructor. Static action paths (/permissions, /bulk-delete) are defined
| BEFORE the /{uuid} routes so the uuid parameter cannot shadow them.
|
*/

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\V1\RoleController;

Route::middleware('auth:api')
    ->controller(RoleController::class)
    ->prefix('roles')
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/permissions', 'permissions');
        Route::delete('/bulk-delete', 'bulkDelete');
        Route::get('/{uuid}', 'show');
        Route::put('/{uuid}', 'update');
        Route::delete('/{uuid}', 'destroy');
        Route::post('/{uuid}/permissions', 'assignPermissions');
        Route::delete('/{uuid}/permissions', 'removePermissions');
        Route::post('/{uuid}/users', 'assignToUsers');
        Route::delete('/{uuid}/users', 'removeFromUsers');
    });
