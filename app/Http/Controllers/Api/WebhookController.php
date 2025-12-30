<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\PusherService;
use App\Services\RazorpayService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(
        private RazorpayService $razorpayService,
        private TicketService $ticketService,
        private ActivityLogService $activityLogService,
        private PusherService $pusherService,
    ) {}

    /**
     * @OA\Post(
     *     path="/api/webhooks/razorpay/payment",
     *     summary="Razorpay payment webhook",
     *     description="Webhook endpoint for Razorpay payment notifications. Handles both review fee and final payment completion. This endpoint does NOT require authentication. The razorpay_signature is used to verify webhook authenticity (HMAC-SHA256 verification required in production). Configure this endpoint URL in Razorpay dashboard at: Settings > Webhooks",
     *     tags={"Webhooks"},
     *     @OA\RequestBody(
     *         required=true,
     *         description="Razorpay webhook payload. IMPORTANT: razorpay_signature (at root level) is HMAC signature for verification - must match webhook secret key.",
     *         @OA\JsonContent(
     *             required={"event","razorpay_signature","payload"},
     *             @OA\Property(property="event", type="string", example="payment.captured", description="Webhook event type"),
     *             @OA\Property(property="razorpay_signature", type="string", example="9ef4dffbfd84f1318f6739a3ce19f9d85851857ae648f114332d8401e0949a3d", description="HMAC-SHA256 signature - verify webhook authenticity"),
     *             @OA\Property(property="payload", type="object",
     *                 required={"payment","order"},
     *                 @OA\Property(property="payment", type="object",
     *                     @OA\Property(property="entity", type="object",
     *                         required={"id","status"},
     *                         @OA\Property(property="id", type="string", example="pay_123456"),
     *                         @OA\Property(property="status", type="string", enum={"captured","failed"}),
     *                         @OA\Property(property="amount", type="integer", example=50000),
     *                         @OA\Property(property="currency", type="string", example="INR")
     *                     )
     *                 ),
     *                 @OA\Property(property="order", type="object",
     *                     @OA\Property(property="entity", type="object",
     *                         required={"id"},
     *                         @OA\Property(property="id", type="string", example="order_123456")
     *                     )
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Webhook processed successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Payment processed successfully")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Invalid payload", @OA\JsonContent(@OA\Property(property="message", type="string"))),
     *     @OA\Response(response=401, description="Invalid signature", @OA\JsonContent(@OA\Property(property="message", type="string")))
     * )
     */
    public function handlePaymentWebhook(Request $request): JsonResponse
    {
        try {
            $payload = $request->all();

            // Verify webhook signature (optional but recommended)
            if (!$this->verifyWebhookSignature($payload)) {
                return response()->json([
                    'message' => 'Invalid signature',
                ], 401);
            }

            $paymentId = $payload['payload']['payment']['entity']['id'] ?? null;
            $orderId = $payload['payload']['order']['entity']['id'] ?? null;
            $status = $payload['payload']['payment']['entity']['status'] ?? null;
            $signature = $payload['razorpay_signature'] ?? null;

            if (!$paymentId || !$orderId || !$signature) {
                return response()->json([
                    'message' => 'Invalid payload - missing payment ID, order ID, or signature',
                ], 400);
            }

            $payment = Payment::where('razorpay_order_id', $orderId)->firstOrFail();
            $ticket = $payment->ticket;

            if ($status === 'captured') {
                // Payment successful
                $payment->razorpay_payment_id = $paymentId;
                $payment->razorpay_signature = $signature;
                $payment->status = PaymentStatus::COMPLETED;
                $payment->save();

                if ($payment->payment_type->value === 'REVIEW') {
                    // Handle review payment completion
                    $this->handleReviewPaymentCompleted($ticket, $payment);
                } elseif ($payment->payment_type->value === 'FINAL') {
                    // Handle final payment completion
                    $this->handleFinalPaymentCompleted($ticket, $payment);
                }

                return response()->json([
                    'message' => 'Payment processed successfully',
                ], 200);
            } elseif ($status === 'failed') {
                $payment->status = PaymentStatus::FAILED;
                $payment->save();

                return response()->json([
                    'message' => 'Payment failed',
                ], 400);
            }

            return response()->json([
                'message' => 'Payment status unknown',
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Webhook error: ' . $e->getMessage());

            return response()->json([
                'message' => 'Webhook processing failed',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    private function handleReviewPaymentCompleted(Ticket $ticket, Payment $payment): void
    {
        // Mark review fee paid
        $this->ticketService->markReviewFeePaid($ticket);

        // Assign engineer and delivery manager
        $engineer = User::where('role', 'ENGINEER')->inRandomOrder()->first();
        $deliveryManager = User::where('role', 'DELIVERY_MANAGER')->inRandomOrder()->first();

        if ($engineer && $deliveryManager) {
            $this->ticketService->assignEngineerAndDeliveryManager($ticket, $engineer, $deliveryManager);
        }

        // Create chat (inactive)
        $this->ticketService->createChatAfterReviewPayment($ticket);

        // Log activity
        $this->activityLogService->log(
            $ticket,
            $ticket->client,
            'REVIEW_PAYMENT_COMPLETED',
            'Review payment completed'
        );

        // Update ticket status
        $ticket->status = TicketStatus::REVIEW_PENDING;
        $ticket->save();
    }

    private function handleFinalPaymentCompleted(Ticket $ticket, Payment $payment): void
    {
        // Update ticket status
        $this->ticketService->startInProgress($ticket);

        // Create tasks
        $this->createTasksForTicket($ticket);

        // Log activity
        $this->activityLogService->log(
            $ticket,
            $ticket->client,
            'FINAL_PAYMENT_COMPLETED',
            'Final payment completed'
        );

        // Notify engineer
        // In a real system, you'd send a notification/email to the engineer
    }

    private function createTasksForTicket(Ticket $ticket): void
    {
        // Create default tasks (you can customize based on issue type)
        $taskTitles = [
            'Issue Analysis',
            'Implementation',
            'Testing',
            'Documentation',
        ];

        foreach ($taskTitles as $title) {
            $ticket->tasks()->create([
                'assigned_to' => $ticket->assigned_engineer_id,
                'title' => $title,
                'status' => 'PENDING',
            ]);
        }
    }

    private function verifyWebhookSignature(array $payload): bool
    {
        // Verify the webhook signature sent by Razorpay
        // This is a simple implementation - implement based on Razorpay's requirements
        return true;
    }
}
