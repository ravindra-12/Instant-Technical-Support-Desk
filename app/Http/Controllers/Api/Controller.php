<?php

namespace App\Http\Controllers\Api;

use Illuminate\Routing\Controller as BaseController;

/**
 * @OA\Info(
 *     title="Instant Technical Support Desk API",
 *     version="1.0.0",
 *     description="Complete REST API for Instant Technical Support Desk system with ticket management, payments, engineer reviews, proposals, task tracking, and real-time chat.",
 *     contact=@OA\Contact(
 *         email="support@example.com",
 *         name="API Support"
 *     ),
 *     license=@OA\License(
 *         name="MIT",
 *         url="https://opensource.org/licenses/MIT"
 *     )
 * )
 * 
 * @OA\Server(
 *     url="http://localhost:8000",
 *     description="API Server"
 * )
 * 
 * @OA\SecurityScheme(
 *     type="http",
 *     description="JWT Token",
 *     name="Token",
 *     in="header",
 *     scheme="bearer",
 *     bearerFormat="JWT",
 *     securityScheme="bearerAuth"
 * )
 * 
 * @OA\Tag(
 *     name="Authentication",
 *     description="User registration, login, and authentication endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Tickets",
 *     description="Ticket creation, listing, and management endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Payments",
 *     description="Razorpay payment order creation and status endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Engineer",
 *     description="Engineer review submission and ticket assignment endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Delivery Manager",
 *     description="Delivery manager proposal and ticket assignment endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Tasks",
 *     description="Task listing and status update endpoints"
 * )
 * 
 * @OA\Tag(
 *     name="Chat",
 *     description="Real-time chat messaging endpoints with Pusher integration"
 * )
 * 
 * @OA\Tag(
 *     name="Webhooks",
 *     description="Webhook endpoints for external service notifications"
 * )
 */
class Controller extends BaseController
{
}
