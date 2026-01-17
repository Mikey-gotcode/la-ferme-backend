<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PaymentsController;
use App\Http\Controllers\TicketsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EventController;
use App\Models\Ticket;
use Illuminate\Container\Attributes\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage as FacadesStorage;
use Google\Client;
use Illuminate\Support\Facades\Auth;

/*
|--------------------------------------------------------------------------
| Public (no auth)
|--------------------------------------------------------------------------
*/
// Buyer actions (no login)
Route::middleware('throttle:api')->group(function () {
    Route::post('/payments/initiate', [PaymentsController::class, 'initiatePayment']);
    Route::get('/payments/status/{checkoutRequestId}', [PaymentsController::class, 'status']);
    Route::post('/payments/callback', [PaymentsController::class, 'stkCallback']);
    Route::post('/payments/register-c2b-urls', [PaymentsController::class, 'registerC2BUrls']);
    Route::post('/payments/confirmation', [PaymentsController::class, 'mpesaConfirmation']);
});

// Auth endpoints (signup/login for scanner/admin)
Route::post('/register', [AuthController::class, 'register']); // scanner signup (or limit via admin later)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');Route::middleware('throttle:api')->group(function () {
    Route::get('/tickets/event/{eventId}', [TicketsController::class, 'getTicketsByEvent']);
    Route::get('/tickets/events/{eventId}', [TicketsController::class, 'getTicketsByEventAndStatus']);
    Route::post('/tickets/by-reference', [TicketsController::class, 'getTicketByReferenceNumber']);
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/{id}', [EventController::class, 'show']);
    Route::get('/tickets', [TicketsController::class, 'index']);
    Route::get('/tickets/{id}/download', [TicketsController::class, 'download'])->name('tickets.download.single');
    Route::get('/tickets/{id}', [TicketsController::class, 'show']);
});

/*
|--------------------------------------------------------------------------
| Authenticated routes (any authenticated user)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/tickets/use', [TicketsController::class, 'useTicket']);
});

/*
|--------------------------------------------------------------------------
| Admin-only
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'role:admin', 'throttle:api'])->prefix('admin')->group(function () {
    Route::post('/create-admin', [AuthController::class, 'createAdmin']);
    Route::get('/tickets/view', [TicketsController::class, 'view']);
    Route::post('/tickets/generate-batch', [TicketsController::class, 'generateBatch']);
    Route::post('/tickets/generate-batch-groups', [TicketsController::class, 'generateBatchForGroups']);
    Route::get('/tickets', [TicketsController::class, 'index']);
    Route::get('/tickets/{id}', [TicketsController::class, 'show']);
    Route::delete('/tickets/{id}', [TicketsController::class, 'destroy']);
    Route::get('/tickets/event/{eventId}', [TicketsController::class, 'getTicketsByEvent']);
    Route::post('/tickets/by-reference', [TicketsController::class, 'getTicketByReferenceNumber']);
    Route::get('/tickets/{id}/download', [TicketsController::class, 'download']);

    Route::get('/payments', [PaymentsController::class, 'index']);
    Route::get('/payments/{id}', [PaymentsController::class, 'show']);
    Route::delete('/payments/{id}', [PaymentsController::class, 'destroy']);

    Route::post('/events', [EventController::class, 'store']);
    Route::put('/events/{id}', [EventController::class, 'update']);
    Route::delete('/events/{id}', [EventController::class, 'destroy']);
});




/*
|--------------------------------------------------------------------------
| Ticket-scanner (verifier)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'role:ticket-scanner'])->group(function () {
    // Verify scanned ticket (preferred - POST with body)
    Route::post('/tickets/verify', [TicketsController::class, 'verify']);
});

Route::get('/google/auth', function () {
    $client = new Client();
    $client->setClientId(config('services.google.client_id'));
    $client->setClientSecret(config('services.google.client_secret'));
    $client->setRedirectUri(config('services.google.redirect'));
    $client->addScope('https://mail.google.com/');
    $client->setAccessType('offline');
    $client->setPrompt('consent');

    return redirect($client->createAuthUrl());
});

Route::get('/google/callback', function () {
    $client = new Client();
    $client->setClientId(config('services.google.client_id'));
    $client->setClientSecret(config('services.google.client_secret'));
    $client->setRedirectUri(config('services.google.redirect'));

    $client->authenticate(request('code'));
    $tokens = $client->getAccessToken();

    dd($tokens); // 👈 this will show you the refresh_token
});
