<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\CreateTicketRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Enums\TicketStatus;

class TicketController extends Controller
{
    public function __construct(
        private TicketService $ticketService,
        private AuthorizationService $authorizationService,
    ) {}

    /**
     * @OA\Post(
     *     path="/api/tickets",
     *     summary="Create a new support ticket",
     *     description="Create a new support ticket. Only clients can create tickets.",
     *     tags={"Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"issue_type","technology_stack","urgency","description"},
     *             @OA\Property(property="issue_type", type="string", example="Bug Fix"),
     *             @OA\Property(property="technology_stack", type="string", example="Laravel, React"),
     *             @OA\Property(property="urgency", type="string", enum={"LOW","MEDIUM","HIGH","CRITICAL"}, example="HIGH"),
     *             @OA\Property(property="deadline", type="string", format="date-time", example="2024-12-31T23:59:59Z", nullable=true),
     *             @OA\Property(property="description", type="string", example="User login functionality is broken")
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Ticket created successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Ticket created successfully"),
     *             @OA\Property(property="ticket", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_code", type="string"),
     *                 @OA\Property(property="client_id", type="integer"),
     *                 @OA\Property(property="status", type="string", example="PAYMENT_PENDING"),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only clients can create tickets"),
     *     @OA\Response(response=422, description="Validation failed")
     * )
     */
    public function create(CreateTicketRequest $request): JsonResponse
    {
        try {
            $ticket = $this->ticketService->createTicket(
                $request->user(),
                $request->validated()
            );

            return response()->json([
                'message' => 'Ticket created successfully',
                'ticket' => $ticket,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create ticket',
                'error' => $e->getMessage(),
            ], 400);
        }
    }


    /**
 * @OA\Post(
 *     path="/api/tickets/store",
 *     summary="Store ticket with external payment data",
 *     description="Store ticket, client details, and payment snapshot exactly as received from external system. No payment verification is done here.",
 *     tags={"Tickets"},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"name","email","mobile","issue","termsAccepted"},
 *
 *             @OA\Property(property="logId", type="integer", example=3),
 *
 *             @OA\Property(property="name", type="string", example="hhhh"),
 *             @OA\Property(property="email", type="string", format="email", example="uuu@gmail.com"),
 *             @OA\Property(property="mobile", type="string", example="8908908999"),
 *             @OA\Property(property="projectName", type="string", example="Seekhoji"),
 *
 *             @OA\Property(property="issue", type="string", example="Client is issue"),
 *             @OA\Property(property="referenceLink", type="string", example="www.seekhoji.com"),
 *             @OA\Property(property="uploadedFile", type="string", example="a160a895-04c7-40f5-a232-0ad61f86574a.jpg"),
 *             @OA\Property(property="termsAccepted", type="boolean", example=true),
 *
 *             @OA\Property(
 *                 property="date",
 *                 type="string",
 *                 format="date-time",
 *                 example="2025-12-29T17:09:23.847368+05:30"
 *             ),
 *
 *             @OA\Property(property="paymentStatus", type="string", example="paid"),
 *             @OA\Property(property="paymentAmount", type="number", example=1299),
 *             @OA\Property(property="transactionId", type="string", example="bz77"),
 *             @OA\Property(property="paymentMode", type="string", example="Razorpay")
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=201,
 *         description="Ticket data stored successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="message", type="string", example="Data saved exactly as image fields"),
 *             @OA\Property(property="ticket_id", type="integer", example=12)
 *         )
 *     ),
 *
 *     @OA\Response(
 *         response=422,
 *         description="Validation error"
 *     ),
 *
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error"
 *     )
 * )
 */


    public function store(Request $request)
{
    // 1️⃣ USER (create or fetch)
    $user = User::firstOrCreate(
        ['email' => $request->email],
        [
            'name' => $request->name,
            'phone' => $request->mobile,
            'company_name' => $request->projectName,
            'password' => bcrypt('default@123'),
            'role' => 'CLIENT',
            'status' => 'active',
        ]
    );

    // 2️⃣ GENERATE SAFE TICKET CODE 
    do {
        $ticketCode = 'TKT-' . strtoupper(Str::random(10));
    } while (Ticket::where('ticket_code', $ticketCode)->exists());

    // 3️⃣ TICKET STORE
    $ticket = Ticket::create([
        'ticket_code' => $ticketCode,
        'client_id' => $user->id,
        'issue_type' => $request->issue,
        'technology_stack' => 'N/A',
        'urgency' => 'LOW',
        'description' => $request->issue,
        'reference_link' => $request->referenceLink,
        'uploaded_file' => $request->uploadedFile,
        'terms_accepted' => $request->termsAccepted,
        'status' => TicketStatus::PAYMENT_PENDING,
    ]);

    // 4️⃣ PAYMENT SNAPSHOT (NO LOGIC)
    if ($request->paymentStatus) {
        $ticket->payments()->create([
            'payment_type' => 'REVIEW',
            'amount' => $request->paymentAmount,
            'razorpay_payment_id' => $request->transactionId,
            'status' => $request->paymentStatus,
            'gateway' => $request->paymentMode,
        ]);
    }

    return response()->json([
        'message' => 'Ticket stored successfully',
        'ticket_code' => $ticket->ticket_code,
        'ticket_id' => $ticket->id,
    ], 201);
}


    /**
     * @OA\Get(
     *     path="/api/tickets",
     *     summary="List all tickets",
     *     description="Get list of tickets filtered by user role. Clients see their own tickets, Engineers see assigned tickets, Delivery Managers see their tickets, Admins see all.",
     *     tags={"Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number",
     *         required=false,
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Tickets fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tickets", type="object",
     *                 @OA\Property(property="data", type="array",
     *                     @OA\Items(type="object",
     *                         @OA\Property(property="id", type="integer"),
     *                         @OA\Property(property="ticket_code", type="string"),
     *                         @OA\Property(property="issue_type", type="string"),
     *                         @OA\Property(property="status", type="string"),
     *                         @OA\Property(property="urgency", type="string"),
     *                         @OA\Property(property="created_at", type="string", format="date-time")
     *                     )
     *                 ),
     *                 @OA\Property(property="meta", type="object",
     *                     @OA\Property(property="current_page", type="integer"),
     *                     @OA\Property(property="total", type="integer")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function list(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Ticket::query();

            // Filter based on role
            if ($user->isClient()) {
                $query->where('client_id', $user->id);
            } elseif ($user->isEngineer()) {
                $query->where('assigned_engineer_id', $user->id);
            } elseif ($user->isDeliveryManager()) {
                $query->where('delivery_manager_id', $user->id);
            }
            // Admin sees all

            $tickets = $query->with(['client', 'assignedEngineer', 'deliveryManager'])
                ->paginate(15);

            return response()->json([
                'tickets' => $tickets,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch tickets',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/tickets/{id}",
     *     summary="Get ticket details",
     *     description="Fetch detailed information about a specific ticket. User must have access to view the ticket.",
     *     tags={"Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Ticket ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Ticket details fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="ticket", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_code", type="string"),
     *                 @OA\Property(property="issue_type", type="string"),
     *                 @OA\Property(property="technology_stack", type="string"),
     *                 @OA\Property(property="urgency", type="string"),
     *                 @OA\Property(property="description", type="string"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="final_amount", type="number", format="double"),
     *                 @OA\Property(property="review_fee_paid", type="boolean"),
     *                 @OA\Property(property="client", type="object"),
     *                 @OA\Property(property="assignedEngineer", type="object"),
     *                 @OA\Property(property="deliveryManager", type="object"),
     *                 @OA\Property(property="payments", type="array", @OA\Items(type="object")),
     *                 @OA\Property(property="engineerReview", type="object"),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - No access to this ticket"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            if (!$this->authorizationService->canViewTicket($request->user(), $ticket)) {
                return response()->json([
                    'message' => 'Forbidden: Cannot view this ticket',
                ], 403);
            }

            $ticket->load(['client', 'assignedEngineer', 'deliveryManager', 'payments', 'engineerReview']);

            return response()->json([
                'ticket' => $ticket,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch ticket',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/tickets/code/{code}",
     *     summary="Get ticket by code",
     *     description="Fetch ticket details using the unique ticket code.",
     *     tags={"Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="code",
     *         in="path",
     *         description="Ticket unique code",
     *         required=true,
     *         @OA\Schema(type="string", example="TKT-20241229-001")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Ticket fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="ticket", type="object")
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function getByCode(Request $request, string $ticketCode): JsonResponse
    {
        try {
            $ticket = Ticket::where('ticket_code', $ticketCode)->firstOrFail();

            if (!$this->authorizationService->canViewTicket($request->user(), $ticket)) {
                return response()->json([
                    'message' => 'Forbidden: Cannot view this ticket',
                ], 403);
            }

            $ticket->load(['client', 'assignedEngineer', 'deliveryManager', 'payments', 'engineerReview']);

            return response()->json([
                'ticket' => $ticket,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Ticket not found',
                'error' => $e->getMessage(),
            ], 404);
        }
    }
}
