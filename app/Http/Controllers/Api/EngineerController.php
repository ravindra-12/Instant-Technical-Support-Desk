<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Requests\SubmitEngineerReviewRequest;
use App\Models\EngineerReview;
use App\Models\Ticket;
use App\Services\ActivityLogService;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EngineerController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
        private ActivityLogService $activityLogService,
    ) {}

    /**
     * @OA\Post(
     *     path="/api/engineer/reviews/submit",
     *     summary="Submit technical review",
     *     description="Submit technical analysis and review for an assigned ticket. Only the assigned engineer can submit.",
     *     tags={"Engineer"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"ticket_id","root_cause","fix_plan","estimated_hours"},
     *             @OA\Property(property="ticket_id", type="integer", example=1),
     *             @OA\Property(property="root_cause", type="string", example="Database connection timeout caused by improper connection pooling"),
     *             @OA\Property(property="fix_plan", type="string", example="Implement connection pool with proper timeout configuration"),
     *             @OA\Property(property="estimated_hours", type="integer", example=4)
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Review submitted successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Review submitted successfully"),
     *             @OA\Property(property="review", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_id", type="integer"),
     *                 @OA\Property(property="engineer_id", type="integer"),
     *                 @OA\Property(property="root_cause", type="string"),
     *                 @OA\Property(property="fix_plan", type="string"),
     *                 @OA\Property(property="estimated_hours", type="integer"),
     *                 @OA\Property(property="created_at", type="string", format="date-time")
     *             ),
     *             @OA\Property(property="ticket_status", type="string", example="UNDER_REVIEW")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Review already submitted or invalid status"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only assigned engineer can submit")
     * )
     */
    public function submitReview(SubmitEngineerReviewRequest $request): JsonResponse
    {
        try {
            $ticket = Ticket::findOrFail($request->ticket_id);
            $engineer = $request->user();

            // Verify authorization
            if (!$this->authorizationService->canSubmitEngineerReview($engineer, $ticket)) {
                return response()->json([
                    'message' => 'Forbidden: Only assigned engineer can submit review',
                ], 403);
            }

            // Verify ticket status
            if ($ticket->status !== TicketStatus::REVIEW_PENDING) {
                return response()->json([
                    'message' => 'Cannot submit review at current ticket status',
                ], 400);
            }

            // Check if review already exists
            if ($ticket->engineerReview) {
                return response()->json([
                    'message' => 'Review already submitted for this ticket',
                ], 400);
            }

            // Create review
            $review = EngineerReview::create([
                'ticket_id' => $ticket->id,
                'engineer_id' => $engineer->id,
                'root_cause' => $request->root_cause,
                'fix_plan' => $request->fix_plan,
                'estimated_hours' => $request->estimated_hours,
            ]);

            // Update ticket status
            $ticket->status = TicketStatus::UNDER_REVIEW;
            $ticket->save();

            // Log activity
            $this->activityLogService->logReviewSubmission($ticket, $engineer);

            return response()->json([
                'message' => 'Review submitted successfully',
                'review' => $review,
                'ticket_status' => $ticket->status->value,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to submit review',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/engineer/tickets",
     *     summary="Get engineer assigned tickets",
     *     description="List all tickets assigned to the current engineer.",
     *     tags={"Engineer"},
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
     *             @OA\Property(property="tickets", type="object")
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only engineers can access")
     * )
     */
    public function getMyTickets(Request $request): JsonResponse
    {
        try {
            $engineer = $request->user();

            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Forbidden: Only engineers can access this',
                ], 403);
            }

            $tickets = Ticket::where('assigned_engineer_id', $engineer->id)
                ->with(['client', 'deliveryManager', 'engineerReview', 'tasks'])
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
     *     path="/api/engineer/reviews/pending",
     *     summary="Get pending reviews for engineer",
     *     description="List all tickets pending engineer review assignment.",
     *     tags={"Engineer"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Pending reviews fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tickets", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="ticket_code", type="string"),
     *                     @OA\Property(property="issue_type", type="string"),
     *                     @OA\Property(property="status", type="string", example="REVIEW_PENDING"),
     *                     @OA\Property(property="client", type="object"),
     *                     @OA\Property(property="created_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only engineers can access")
     * )
     */
    public function getPendingReviews(Request $request): JsonResponse
    {
        try {
            $engineer = $request->user();

            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Forbidden: Only engineers can access this',
                ], 403);
            }

            $tickets = Ticket::where('assigned_engineer_id', $engineer->id)
                ->where('status', TicketStatus::REVIEW_PENDING)
                ->with(['client', 'deliveryManager'])
                ->get();

            return response()->json([
                'tickets' => $tickets,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch pending reviews',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
