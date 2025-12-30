<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Http\Requests\CreateRazorpayOrderRequest;
use App\Models\Payment;
use App\Models\Ticket;
use App\Services\AuthorizationService;
use App\Services\RazorpayService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private RazorpayService $razorpayService,
        private AuthorizationService $authorizationService,
        private TicketService $ticketService,
    ) {}

    /**
     * @OA\Post(
     *     path="/api/payments/create-order",
     *     summary="Create Razorpay payment order",
     *     description="Create a Razorpay order for ticket payment (review fee or final amount). Returns order details for client-side payment processing. Review fee is fixed at ₹500, final amount is variable.",
     *     tags={"Payments"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         description="Payment order creation request",
     *         @OA\JsonContent(
     *             required={"ticket_id","payment_type"},
     *             @OA\Property(property="ticket_id", type="integer", example=1, description="Ticket ID to create payment for"),
     *             @OA\Property(property="payment_type", type="string", enum={"REVIEW","FINAL"}, example="REVIEW", description="REVIEW=₹500 fixed, FINAL=variable amount")
     *         )
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Order created successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Order created successfully"),
     *             @OA\Property(property="order", type="object",
     *                 @OA\Property(property="id", type="string", example="order_1234567890"),
     *                 @OA\Property(property="amount", type="integer", example=50000, description="Amount in paise (1 rupee = 100 paise)"),
     *                 @OA\Property(property="amount_paid", type="integer", example=0),
     *                 @OA\Property(property="status", type="string", example="created"),
     *                 @OA\Property(property="currency", type="string", example="INR")
     *             ),
     *             @OA\Property(property="payment_id", type="integer", example=1, description="Database payment record ID")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Cannot pay at this stage or invalid request", @OA\JsonContent(@OA\Property(property="message", type="string"))),
     *     @OA\Response(response=401, description="Unauthorized - authentication required", @OA\JsonContent(@OA\Property(property="message", type="string"))),
     *     @OA\Response(response=403, description="Forbidden - cannot pay for other clients' tickets", @OA\JsonContent(@OA\Property(property="message", type="string", example="Forbidden: Can only pay for your own tickets")))
     * )
     */
    public function createOrder(CreateRazorpayOrderRequest $request): JsonResponse
    {
        try {
            $ticket = Ticket::findOrFail($request->ticket_id);
            $user = $request->user();

            // Verify authorization
            if ($ticket->client_id !== $user->id) {
                return response()->json([
                    'message' => 'Forbidden: Can only pay for your own tickets',
                ], 403);
            }

            $paymentType = $request->payment_type;

            // Validate business rules
            if ($paymentType === 'REVIEW' && !$this->ticketService->canClientPayReview($ticket)) {
                return response()->json([
                    'message' => 'Cannot pay review fee at this stage',
                ], 400);
            }

            if ($paymentType === 'FINAL' && !$this->ticketService->canClientPayFinal($ticket)) {
                return response()->json([
                    'message' => 'Cannot pay final amount at this stage',
                ], 400);
            }

            // Determine amount
            $amount = $paymentType === 'REVIEW' ? 500 : $ticket->final_amount; // Review fee = ₹500

            // Create Razorpay order
            $order = $this->razorpayService->createOrder($ticket, $paymentType, $amount);

            // Create payment record
            $payment = Payment::create([
                'ticket_id' => $ticket->id,
                'payment_type' => $paymentType,
                'amount' => $amount,
                'razorpay_order_id' => $order['id'],
                'status' => PaymentStatus::PENDING,
            ]);

            return response()->json([
                'message' => 'Order created successfully',
                'order' => $order,
                'payment_id' => $payment->id,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create order',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/payments/ticket/{ticket_id}",
     *     summary="Get ticket payment status",
     *     description="Fetch all payments for a specific ticket. Only accessible to ticket client.",
     *     tags={"Payments"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(
     *         name="ticket_id",
     *         in="path",
     *         description="Ticket ID",
     *         required=true,
     *         @OA\Schema(type="integer")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Payments fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="payments", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="ticket_id", type="integer"),
     *                     @OA\Property(property="payment_type", type="string", enum={"REVIEW","FINAL"}),
     *                     @OA\Property(property="amount", type="number", format="double"),
     *                     @OA\Property(property="status", type="string", enum={"PENDING","COMPLETED","FAILED","REFUNDED"}),
     *                     @OA\Property(property="razorpay_order_id", type="string"),
     *                     @OA\Property(property="razorpay_payment_id", type="string"),
     *                     @OA\Property(property="created_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function getPaymentStatus(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            if ($ticket->client_id !== $request->user()->id) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $payments = $ticket->payments()->get();

            return response()->json([
                'payments' => $payments,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch payments',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
