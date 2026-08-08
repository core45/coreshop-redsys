<?php

declare(strict_types=1);

use Core45\RedSys\Http\Controllers\RedSysController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| RedSys Routes
|--------------------------------------------------------------------------
|
| URIs and route names are byte-identical to the ones the host previously
| declared in routes/web.php, so nothing that already points at them breaks.
|
| Wrapped in the 'web' middleware group deliberately: loadRoutesFrom()
| registers routes with no middleware at all, and these routes depend
| entirely on the session — RedSysController::redirect() pulls the signed
| form parameters that RedSysPaymentMethod::processPayment() put there, and
| both read/write through the same session driver. Without 'web' the
| session is never started and redirect() would submit an empty form.
|
*/

Route::middleware('web')->group(function (): void {
    Route::get('/redsys/ok', [RedSysController::class, 'ok'])->name('redsys.response.ok');
    Route::get('/redsys/ko', [RedSysController::class, 'ko'])->name('redsys.response.ko');
    Route::get('/redsys/notification', [RedSysController::class, 'notification'])->name('redsys.response.notification');
    Route::get('/redsys-redirect', [RedSysController::class, 'redirect'])->name('redsys.redirect');
});
