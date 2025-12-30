<?php

use App\Http\Controllers\Api\AdminAssignmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ClientTicketController;
use App\Http\Controllers\Api\DeliveryManagerController;
use App\Http\Controllers\Api\EngineerController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ===========================================
// PUBLIC ROUTES (No Token Required)
// ===========================================

Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);


Route::post('/tickets/store', [TicketController::class, 'store']);


// Webhooks (should verify signature)
Route::post('/webhooks/razorpay/payment', [WebhookController::class, 'handlePaymentWebhook']);

// ===========================================
// PROTECTED ROUTES (JWT Token Required)
// ===========================================

Route::middleware('auth:api')->group(function () {

    // ==========================================
    // AUTH
    // ==========================================
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/refresh', [AuthController::class, 'refresh']);

    // ==========================================
    // TICKETS (All Roles)
    // ==========================================
    Route::prefix('/tickets')->group(function () {
        Route::post('/', [TicketController::class, 'create'])->middleware('role:CLIENT');
        Route::get('/', [TicketController::class, 'list']);
        Route::get('/{ticket}', [TicketController::class, 'show']);
        Route::get('/code/{ticketCode}', [TicketController::class, 'getByCode']);
    });

    // ==========================================
    // CLIENT TICKET MANAGEMENT
    // ==========================================
    Route::prefix('/client/tickets')->middleware('role:CLIENT')->group(function () {
        Route::get('/', [ClientTicketController::class, 'index']);
        Route::get('/summary', [ClientTicketController::class, 'getSummary']);
        Route::get('/status/{status}', [ClientTicketController::class, 'getByStatus']);
        Route::get('/{ticket}', [ClientTicketController::class, 'show']);
        Route::put('/{ticket}', [ClientTicketController::class, 'update']);
        Route::delete('/{ticket}', [ClientTicketController::class, 'destroy']);
    });

    // ==========================================
    // PAYMENTS
    // ==========================================
    Route::prefix('/payments')->group(function () {
        Route::post('/create-order', [PaymentController::class, 'createOrder'])->middleware('role:CLIENT');
        Route::get('/ticket/{ticket}', [PaymentController::class, 'getPaymentStatus'])->middleware('role:CLIENT');
    });

    // ==========================================
    // ENGINEER ROUTES
    // ==========================================
    Route::prefix('/engineer')->middleware('role:ENGINEER')->group(function () {
        Route::post('/reviews/submit', [EngineerController::class, 'submitReview']);
        Route::get('/tickets', [EngineerController::class, 'getMyTickets']);
        Route::get('/reviews/pending', [EngineerController::class, 'getPendingReviews']);

        // Tasks
        Route::prefix('/tasks')->group(function () {
            Route::get('/', [TaskController::class, 'getMyTasks']);
            Route::get('/pending', [TaskController::class, 'getPendingTasks']);
            Route::post('/update-status', [TaskController::class, 'updateStatus']);
        });
    });

    // ==========================================
    // DELIVERY MANAGER ROUTES
    // ==========================================
    Route::prefix('/delivery-manager')->middleware('role:DELIVERY_MANAGER')->group(function () {
        Route::post('/proposals/send', [DeliveryManagerController::class, 'sendProposal']);
        Route::get('/tickets', [DeliveryManagerController::class, 'getMyTickets']);
        Route::get('/proposals/pending', [DeliveryManagerController::class, 'getPendingProposals']);
    });

    // ==========================================
    // CHAT & MESSAGING
    // ==========================================
    Route::prefix('/chats')->group(function () {
        Route::get('/{chat}', [ChatController::class, 'getChat']);
        Route::get('/ticket/{ticket}', [ChatController::class, 'getChatByTicket']);
        Route::post('/messages', [ChatController::class, 'sendMessage']);
        Route::get('/{chat}/messages', [ChatController::class, 'listMessages']);
    });

    // Pusher authentication
    Route::post('/pusher/auth', [ChatController::class, 'getPusherAuthToken']);

    // ==========================================
    // TASKS (General Access)
    // ==========================================
    Route::prefix('/tasks')->group(function () {
        Route::get('/ticket/{ticket}', [TaskController::class, 'list']);
    });

    // ==========================================
    // ADMIN ASSIGNMENT ROUTES
    // ==========================================
    Route::prefix('/admin')->middleware('role:ADMIN')->group(function () {
        // Ticket Assignment
        Route::prefix('/tickets')->group(function () {
            Route::post('/assign', [AdminAssignmentController::class, 'assignTicket']);
            Route::post('/{ticket}/reassign', [AdminAssignmentController::class, 'reassignTicket']);
        });

        // Task Assignment
        Route::prefix('/tasks')->group(function () {
            Route::post('/assign', [AdminAssignmentController::class, 'assignTask']);
        });

        // Available Users
        Route::get('/available-engineers', [AdminAssignmentController::class, 'getAvailableEngineers']);
        Route::get('/available-delivery-managers', [AdminAssignmentController::class, 'getAvailableDeliveryManagers']);
    });

});



