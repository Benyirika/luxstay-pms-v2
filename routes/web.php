<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientAuthController;
use App\Http\Controllers\HousekeepingAndPublicController;
use App\Http\Controllers\ReceptionDashboardController;
use App\Http\Controllers\ReservationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Portal Público Web (tipo Booking) y Libro de Reclamaciones público
Route::get('/', fn () => redirect()->route('public.booking'));
Route::get('/reservar', [HousekeepingAndPublicController::class, 'publicBooking'])->name('public.booking');
Route::post('/reservar', [HousekeepingAndPublicController::class, 'storePublicPreReservation'])
    ->middleware('throttle:10,1')
    ->name('public.booking.store');

Route::get('/libro-reclamaciones', [HousekeepingAndPublicController::class, 'complaintsIndex'])->name('complaints.index');
Route::post('/libro-reclamaciones', [HousekeepingAndPublicController::class, 'storeComplaint'])
    ->middleware('throttle:5,1')
    ->name('complaints.store');

// Autenticación de Clientes (Portal Web Booking + Google OAuth) con Rate Limiting (HTTP 429)
Route::post('/cliente/registro', [ClientAuthController::class, 'register'])
    ->middleware('throttle:5,1')
    ->name('client.register');
Route::post('/cliente/login', [ClientAuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('client.login');
Route::get('/auth/google', [ClientAuthController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [ClientAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// Autenticación de Personal Interno con Rate Limiting (HTTP 429)
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->name('login.submit');
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Endpoint de Sincronización en Tiempo Real (HTTP 200 OK sin caché)
Route::get('/api/sync-fingerprint', function () {
    $roomsHash = \App\Domain\Hotel\Models\Room::max('updated_at') . '_' . \App\Domain\Hotel\Models\Room::where('status', 'dirty')->count() . '_' . \App\Domain\Hotel\Models\Room::where('status', 'blocked')->count();
    $resHash = \App\Domain\Reservations\Models\Reservation::max('updated_at') . '_' . \App\Domain\Reservations\Models\Reservation::count();
    $hkHash = \App\Domain\Incidents\Models\HousekeepingReport::max('updated_at') . '_' . \App\Domain\Incidents\Models\HousekeepingReport::where('status', 'open')->count();

    return response()->json([
        'status'      => 200,
        'fingerprint' => md5($roomsHash . '|' . $resHash . '|' . $hkHash),
    ], 200)->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->middleware('auth')->name('api.sync-fingerprint');

// Rutas Exclusivas Administrador Maestro (Cabeceras No-Cache para invalidar historial tras Logout)
Route::middleware(['auth', 'role:admin', 'cache.headers:no_store;no_cache;must_revalidate;max_age=0'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/usuarios', [AdminDashboardController::class, 'users'])->name('users.index');
        Route::post('/usuarios', [AdminDashboardController::class, 'storeUser'])->name('users.store');
        Route::patch('/usuarios/{user}/toggle', [AdminDashboardController::class, 'toggleUserStatus'])->name('users.toggle');
        Route::get('/divisas', [AdminDashboardController::class, 'rates'])->name('rates.index');
        Route::post('/divisas', [AdminDashboardController::class, 'storeRate'])->name('rates.store');
        Route::get('/divisas/live', [AdminDashboardController::class, 'liveRatesJson'])->name('rates.live');
        Route::get('/servicios-extra', [AdminDashboardController::class, 'extraServices'])->name('extras.index');
        Route::post('/servicios-extra', [AdminDashboardController::class, 'storeExtraService'])->name('extras.store');
        Route::put('/servicios-extra/{extraService}', [AdminDashboardController::class, 'updateExtraService'])->name('extras.update');
        Route::delete('/servicios-extra/{extraService}', [AdminDashboardController::class, 'destroyExtraService'])->name('extras.destroy');
    });

// Rutas Operativas Recepción + Admin (Cabeceras No-Cache)
Route::middleware(['auth', 'role:admin|recepcion', 'cache.headers:no_store;no_cache;must_revalidate;max_age=0'])
    ->group(function () {
        Route::get('/recepcion', [ReceptionDashboardController::class, 'index'])->name('reception.dashboard');
        Route::post('/reservas/{reservation}/cambiar-habitacion', [ReceptionDashboardController::class, 'changeRoom'])->name('reservations.change-room');

        Route::get('/reservas', [ReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservas/nueva', [ReservationController::class, 'create'])->name('reservations.create');
        Route::post('/reservas', [ReservationController::class, 'store'])->name('reservations.store');
        Route::post('/reservas/{reservation}/confirmar', [ReservationController::class, 'confirmPreReservation'])->name('reservations.confirm');
        Route::get('/reservas/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');

        Route::post('/reservas/{reservation}/extras', [ReservationController::class, 'addExtra'])->name('reservations.extras.store');
        Route::post('/reservas/{reservation}/pagos', [ReservationController::class, 'addPayment'])->name('reservations.payments.store');
        Route::post('/reservas/{reservation}/check-in', [ReservationController::class, 'checkIn'])->name('reservations.checkin');
        Route::post('/reservas/{reservation}/check-out', [ReservationController::class, 'checkOut'])->name('reservations.checkout');
        Route::post('/reservas/{reservation}/cancelar', [ReservationController::class, 'cancel'])->name('reservations.cancel');
        Route::post('/reservas/{reservation}/destrozos', [ReservationController::class, 'storeDamage'])->name('reservations.damages.store');
        Route::post('/destrozos/{damage}/firmar-acta', [ReservationController::class, 'signDamageAct'])->name('damages.sign-act');
        Route::get('/reservas/{reservation}/ficha-policial-pdf', [ReservationController::class, 'policeReportPdf'])->name('reservations.police-pdf');

        Route::patch('/libro-reclamaciones/{complaint}/responder', [HousekeepingAndPublicController::class, 'replyComplaint'])->name('complaints.reply');
    });

// Rutas Housekeeping PWA + Recepción + Admin (Cabeceras No-Cache)
Route::middleware(['auth', 'role:admin|recepcion|housekeeping', 'cache.headers:no_store;no_cache;must_revalidate;max_age=0'])
    ->prefix('housekeeping')
    ->name('housekeeping.')
    ->group(function () {
        Route::get('/', [HousekeepingAndPublicController::class, 'housekeepingIndex'])->name('index');
        Route::patch('/habitaciones/{room}/limpia', [HousekeepingAndPublicController::class, 'markRoomClean'])->name('rooms.clean');
        Route::post('/reportes', [HousekeepingAndPublicController::class, 'storeHousekeepingReport'])->name('reports.store');
        Route::patch('/reportes/{report}/resolver', [HousekeepingAndPublicController::class, 'resolveHousekeepingReport'])->name('reports.resolve');
    });