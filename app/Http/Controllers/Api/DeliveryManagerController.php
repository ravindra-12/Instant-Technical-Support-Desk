<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Requests\SendProposalRequest;
use App\Models\Ticket;
use App\Services\ActivityLogService;
use App\Services\AuthorizationService;
use App\Services\PusherService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryManagerController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
        private ActivityLogService $activityLogService,
        private TicketService $ticketService,
        private PusherService $pusherService,
    ) {}

    /**
     * @OA\Post(
     *     path="/api/delivery-manager/proposals/send",
     *     summary="Send proposal to client",
     *     description="Send project proposal with final amount to client. Activates chat after proposal is sent. Only assigned delivery manager can send.",
     *     tags={"Delivery Manager"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"ticket_id","final_amount"},
     *             @OA\Property(property="ticket_id", type="integer", example=1),
     *             @OA\Property(property="final_amount", type="number", format="double", example=15000)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Proposal sent successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Proposal sent successfully"),
     *             @OA\Property(property="ticket", type="object"),
     *             @OA\Property(property="ticket_status", type="string", example="PROPOSAL_SENT")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Invalid ticket status or engineer review not submitted"),
     *     @OA\Response(response=403, description="Forbidden - Only assigned delivery manager can send"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function sendProposal(SendProposalRequest $request): JsonResponse
    {
        try {
            $ticket = Ticket::findOrFail($request->ticket_id);
            $deliveryManager = $request->user();

            // Verify authorization
            if (!$this->authorizationService->canSendProposal($deliveryManager, $ticket)) {
                return response()->json([
                    'message' => 'Forbidden: Only assigned delivery manager can send proposal',
                ], 403);
            }

            // Verify ticket status
            if ($ticket->status !== TicketStatus::UNDER_REVIEW) {
                return response()->json([
                    'message' => 'Cannot send proposal at current ticket status',
                ], 400);
            }

            // Check if engineer review exists
            if (!$ticket->engineerReview) {
                return response()->json([
                    'message' => 'Engineer review must be submitted before proposal',
                ], 400);
            }

            // Set final amount
            $this->ticketService->setFinalAmount($ticket, $request->final_amount);

            // Update ticket status
            $ticket->status = TicketStatus::PROPOSAL_SENT;
            $ticket->save();

            // Activate chat
            $chat = $ticket->chat;
            if ($chat) {
                $this->ticketService->activateChat($chat, $ticket, $this->pusherService);
            }

            // Log activity
            $this->activityLogService->logProposalSent($ticket, $deliveryManager, $request->final_amount);

            return response()->json([
                'message' => 'Proposal sent successfully',
                'ticket' => $ticket,
                'ticket_status' => $ticket->status->value,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to send proposal',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/delivery-manager/tickets",
     *     summary="Get delivery manager assigned tickets",
     *     description="List all tickets assigned to the current delivery manager.",
     *     tags={"Delivery Manager"},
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
     *     @OA\Response(response=403, description="Forbidden - Only delivery managers can access")
     * )
     */
    public function getMyTickets(Request $request): JsonResponse
    {
        try {
            $deliveryManager = $request->user();

            if (!$deliveryManager->isDeliveryManager()) {
                return response()->json([
                    'message' => 'Forbidden: Only delivery managers can access this',
                ], 403);
            }

            $tickets = Ticket::where('delivery_manager_id', $deliveryManager->id)
                ->with(['client', 'assignedEngineer', 'engineerReview'])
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
     *     path="/api/delivery-manager/proposals/pending",
     *     summary="Get pending proposals for delivery manager",
     *     description="List all tickets waiting for delivery manager proposal.",
     *     tags={"Delivery Manager"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Pending proposals fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tickets", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="ticket_code", type="string"),
     *                     @OA\Property(property="status", type="string", example="UNDER_REVIEW"),
     *                     @OA\Property(property="client", type="object"),
     *                     @OA\Property(property="assignedEngineer", type="object"),
     *                     @OA\Property(property="engineerReview", type="object")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only delivery managers can access")
     * )
     */
    public function getPendingProposals(Request $request): JsonResponse
    {
        try {
            $deliveryManager = $request->user();

            if (!$deliveryManager->isDeliveryManager()) {
                return response()->json([
                    'message' => 'Forbidden: Only delivery managers can access this',
                ], 403);
            }

            $tickets = Ticket::where('delivery_manager_id', $deliveryManager->id)
                ->where('status', TicketStatus::UNDER_REVIEW)
                ->with(['client', 'assignedEngineer', 'engineerReview'])
                ->get();

            return response()->json([
                'tickets' => $tickets,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch pending proposals',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
