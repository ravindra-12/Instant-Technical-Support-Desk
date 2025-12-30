<?php

namespace App\Http\Controllers\Api;

use App\Models\Ticket;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientTicketController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
    ) {}

    /**
     * @OA\Get(
     *     path="/api/client/tickets",
     *     summary="Get all client tickets",
     *     description="Retrieve all tickets created by the authenticated client with pagination.",
     *     tags={"Client Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="page",
     *         in="query",
     *         description="Page number for pagination",
     *         required=false,
     *         @OA\Schema(type="integer", default=1)
     *     ),
     *     @OA\Parameter(
     *         name="status",
     *         in="query",
     *         description="Filter by ticket status",
     *         required=false,
     *         @OA\Schema(type="string", enum={"PAYMENT_PENDING","REVIEW_PENDING","UNDER_REVIEW","PROPOSAL_SENT","IN_PROGRESS","QA_IN_PROGRESS","COMPLETED","CANCELLED"})
     *     ),
     *     @OA\Parameter(
     *         name="urgency",
     *         in="query",
     *         description="Filter by urgency level",
     *         required=false,
     *         @OA\Schema(type="string", enum={"LOW","MEDIUM","HIGH","CRITICAL"})
     *     ),
     *     @OA\Parameter(
     *         name="sort_by",
     *         in="query",
     *         description="Sort by field (created_at, urgency, status)",
     *         required=false,
     *         @OA\Schema(type="string", default="created_at")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Tickets retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Tickets retrieved successfully"),
     *             @OA\Property(property="data", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="ticket_code", type="string", example="TKT-20241229-001"),
     *                     @OA\Property(property="issue_type", type="string", example="Bug Fix"),
     *                     @OA\Property(property="technology_stack", type="string", example="Laravel, React"),
     *                     @OA\Property(property="urgency", type="string", example="HIGH"),
     *                     @OA\Property(property="status", type="string", example="PAYMENT_PENDING"),
     *                     @OA\Property(property="description", type="string"),
     *                     @OA\Property(property="deadline", type="string", format="date-time"),
     *                     @OA\Property(property="review_fee_paid", type="boolean"),
     *                     @OA\Property(property="final_amount", type="number", format="double"),
     *                     @OA\Property(property="created_at", type="string", format="date-time"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="current_page", type="integer"),
     *                 @OA\Property(property="total", type="integer"),
     *                 @OA\Property(property="per_page", type="integer")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Ticket::where('client_id', $user->id);

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->input('status'));
            }

            // Filter by urgency
            if ($request->has('urgency')) {
                $query->where('urgency', $request->input('urgency'));
            }

            // Sort
            $sortBy = $request->input('sort_by', 'created_at');
            $sortOrder = $request->input('sort_order', 'desc');
            if (in_array($sortBy, ['created_at', 'urgency', 'status'])) {
                $query->orderBy($sortBy, $sortOrder);
            }

            $tickets = $query->with(['client', 'assignedEngineer', 'deliveryManager', 'payments', 'engineerReview'])
                ->paginate(15);

            return response()->json([
                'message' => 'Tickets retrieved successfully',
                'data' => $tickets->items(),
                'meta' => [
                    'current_page' => $tickets->currentPage(),
                    'total' => $tickets->total(),
                    'per_page' => $tickets->perPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve tickets',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/client/tickets/{id}",
     *     summary="Get single ticket details",
     *     description="Retrieve detailed information about a specific client ticket including related data.",
     *     tags={"Client Tickets"},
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
     *         description="Ticket details retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Ticket retrieved successfully"),
     *             @OA\Property(property="ticket", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_code", type="string"),
     *                 @OA\Property(property="issue_type", type="string"),
     *                 @OA\Property(property="technology_stack", type="string"),
     *                 @OA\Property(property="urgency", type="string"),
     *                 @OA\Property(property="description", type="string"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="deadline", type="string", format="date-time"),
     *                 @OA\Property(property="review_fee_paid", type="boolean"),
     *                 @OA\Property(property="final_amount", type="number", format="double"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="client", type="object"),
     *                 @OA\Property(property="assignedEngineer", type="object"),
     *                 @OA\Property(property="deliveryManager", type="object"),
     *                 @OA\Property(property="payments", type="array", @OA\Items(type="object")),
     *                 @OA\Property(property="engineerReview", type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Access denied"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if ticket belongs to client
            if ($ticket->client_id !== $user->id) {
                return response()->json([
                    'message' => 'Forbidden: This ticket does not belong to you',
                ], 403);
            }

            $ticket->load(['client', 'assignedEngineer', 'deliveryManager', 'payments', 'engineerReview']);

            return response()->json([
                'message' => 'Ticket retrieved successfully',
                'ticket' => $ticket,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve ticket',
                'error' => $e->getMessage(),
            ], 404);
        }
    }

    /**
     * @OA\Put(
     *     path="/api/client/tickets/{id}",
     *     summary="Update client ticket",
     *     description="Update ticket details. Only clients who own the ticket can update. Only tickets in PAYMENT_PENDING status can be edited.",
     *     tags={"Client Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Ticket ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="issue_type", type="string", example="Bug Fix", nullable=true),
     *             @OA\Property(property="technology_stack", type="string", example="Laravel, React", nullable=true),
     *             @OA\Property(property="urgency", type="string", enum={"LOW","MEDIUM","HIGH","CRITICAL"}, nullable=true),
     *             @OA\Property(property="deadline", type="string", format="date-time", nullable=true),
     *             @OA\Property(property="description", type="string", nullable=true)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Ticket updated successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Ticket updated successfully"),
     *             @OA\Property(property="ticket", type="object")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Cannot update - Ticket already in progress or other status"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Access denied"),
     *     @OA\Response(response=404, description="Ticket not found"),
     *     @OA\Response(response=422, description="Validation failed")
     * )
     */
    public function update(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if ticket belongs to client
            if ($ticket->client_id !== $user->id) {
                return response()->json([
                    'message' => 'Forbidden: This ticket does not belong to you',
                ], 403);
            }

            // Check if ticket can be edited (only PAYMENT_PENDING status)
            if ($ticket->status !== 'PAYMENT_PENDING') {
                return response()->json([
                    'message' => 'Cannot update ticket - Ticket is already in progress or completed',
                    'current_status' => $ticket->status,
                ], 400);
            }

            // Validate input
            $validated = $request->validate([
                'issue_type' => 'nullable|string|max:255',
                'technology_stack' => 'nullable|string|max:255',
                'urgency' => 'nullable|string|in:LOW,MEDIUM,HIGH,CRITICAL',
                'deadline' => 'nullable|date',
                'description' => 'nullable|string|max:1000',
            ]);

            // Update only provided fields
            $ticket->update(array_filter($validated, fn($value) => $value !== null));

            return response()->json([
                'message' => 'Ticket updated successfully',
                'ticket' => $ticket->fresh(),
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update ticket',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Delete(
     *     path="/api/client/tickets/{id}",
     *     summary="Delete client ticket",
     *     description="Delete a ticket. Only clients who own the ticket can delete. Only tickets in PAYMENT_PENDING status can be deleted.",
     *     tags={"Client Tickets"},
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
     *         description="Ticket deleted successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Ticket deleted successfully"),
     *             @OA\Property(property="ticket_id", type="integer")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Cannot delete - Ticket already in progress or other status"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Access denied"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function destroy(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if ticket belongs to client
            if ($ticket->client_id !== $user->id) {
                return response()->json([
                    'message' => 'Forbidden: This ticket does not belong to you',
                ], 403);
            }

            // Check if ticket can be deleted (only PAYMENT_PENDING status)
            if ($ticket->status !== 'PAYMENT_PENDING') {
                return response()->json([
                    'message' => 'Cannot delete ticket - Ticket is already in progress or completed',
                    'current_status' => $ticket->status,
                ], 400);
            }

            $ticketId = $ticket->id;
            $ticket->delete();

            return response()->json([
                'message' => 'Ticket deleted successfully',
                'ticket_id' => $ticketId,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete ticket',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/client/tickets/status/{status}",
     *     summary="Get tickets by status",
     *     description="Retrieve tickets filtered by specific status for the authenticated client.",
     *     tags={"Client Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="status",
     *         in="path",
     *         description="Ticket status",
     *         required=true,
     *         @OA\Schema(type="string", enum={"PAYMENT_PENDING","REVIEW_PENDING","UNDER_REVIEW","PROPOSAL_SENT","IN_PROGRESS","QA_IN_PROGRESS","COMPLETED","CANCELLED"})
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Tickets retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="status", type="string"),
     *             @OA\Property(property="count", type="integer"),
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function getByStatus(Request $request, string $status): JsonResponse
    {
        try {
            $user = $request->user();
            
            // Validate status
            $validStatuses = ['PAYMENT_PENDING', 'REVIEW_PENDING', 'UNDER_REVIEW', 'PROPOSAL_SENT', 'IN_PROGRESS', 'QA_IN_PROGRESS', 'COMPLETED', 'CANCELLED'];
            if (!in_array($status, $validStatuses)) {
                return response()->json([
                    'message' => 'Invalid status',
                    'valid_statuses' => $validStatuses,
                ], 400);
            }

            $tickets = Ticket::where('client_id', $user->id)
                ->where('status', $status)
                ->with(['client', 'assignedEngineer', 'deliveryManager', 'payments', 'engineerReview'])
                ->get();

            return response()->json([
                'message' => 'Tickets retrieved successfully',
                'status' => $status,
                'count' => $tickets->count(),
                'data' => $tickets,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve tickets',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/client/tickets-summary",
     *     summary="Get client tickets summary",
     *     description="Get a summary of client tickets grouped by status with counts.",
     *     tags={"Client Tickets"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Summary retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="summary", type="object",
     *                 @OA\Property(property="total", type="integer", example=10),
     *                 @OA\Property(property="payment_pending", type="integer", example=2),
     *                 @OA\Property(property="review_pending", type="integer", example=1),
     *                 @OA\Property(property="under_review", type="integer", example=1),
     *                 @OA\Property(property="proposal_sent", type="integer", example=1),
     *                 @OA\Property(property="in_progress", type="integer", example=2),
     *                 @OA\Property(property="qa_in_progress", type="integer", example=1),
     *                 @OA\Property(property="completed", type="integer", example=1),
     *                 @OA\Property(property="cancelled", type="integer", example=0)
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized")
     * )
     */
    public function getSummary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $query = Ticket::where('client_id', $user->id);

            $summary = [
                'total' => $query->count(),
                'payment_pending' => $query->where('status', 'PAYMENT_PENDING')->count(),
                'review_pending' => $query->where('status', 'REVIEW_PENDING')->count(),
                'under_review' => $query->where('status', 'UNDER_REVIEW')->count(),
                'proposal_sent' => $query->where('status', 'PROPOSAL_SENT')->count(),
                'in_progress' => $query->where('status', 'IN_PROGRESS')->count(),
                'qa_in_progress' => $query->where('status', 'QA_IN_PROGRESS')->count(),
                'completed' => $query->where('status', 'COMPLETED')->count(),
                'cancelled' => $query->where('status', 'CANCELLED')->count(),
            ];

            return response()->json([
                'message' => 'Summary retrieved successfully',
                'summary' => $summary,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve summary',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
