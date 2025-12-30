<?php

namespace App\Services;

use App\Models\Ticket;
use Razorpay\Api\Api;

class RazorpayService
{
    protected Api $api;

    public function __construct()
    {
        $this->api = new Api(
            config('services.razorpay.key_id'),
            config('services.razorpay.key_secret')
        );
    }

    public function createOrder(Ticket $ticket, string $paymentType, float $amount): array
    {
        $orderData = [
            'amount' => (int)($amount * 100), // Convert to paise
            'currency' => 'INR',
            'receipt' => $ticket->ticket_code . '_' . $paymentType,
            'notes' => [
                'ticket_id' => $ticket->id,
                'ticket_code' => $ticket->ticket_code,
                'payment_type' => $paymentType,
            ],
        ];

        $order = $this->api->order->create($orderData);

        return [
            'id' => $order['id'],
            'amount' => $order['amount'],
            'currency' => $order['currency'],
            'receipt' => $order['receipt'],
        ];
    }

    public function verifySignature(string $orderId, string $paymentId, string $signature): bool
    {
        try {
            $this->api->utility->verifyPaymentSignature([
                'razorpay_order_id' => $orderId,
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature,
            ]);

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function refundPayment(string $paymentId, float $amount): array
    {
        try {
            $refund = $this->api->payment->fetch($paymentId)->refund([
                'amount' => (int)($amount * 100), // Convert to paise
            ]);

            return [
                'success' => true,
                'refund_id' => $refund['id'],
                'amount' => $refund['amount'] / 100, // Convert back from paise
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getPaymentDetails(string $paymentId): ?array
    {
        try {
            $payment = $this->api->payment->fetch($paymentId);

            return [
                'id' => $payment['id'],
                'amount' => $payment['amount'] / 100,
                'status' => $payment['status'],
                'method' => $payment['method'],
                'currency' => $payment['currency'],
            ];
        } catch (\Exception $e) {
            return null;
        }
    }
}
