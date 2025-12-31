<?php

namespace App\Http\Controllers\Api;

use App\Models\Ticket;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAssignmentController extends Controller
{
    /**
     * @OA\Post(
     *     path="/api/admin/tickets/assign",
     *     summary="Assign engineer and delivery manager to ticket",
     *     description="Manually assign engineer and delivery manager to a ticket. Only admins can perform this action. Updates ticket status and creates inactive chat.",
     *     tags={"Admin Assignment"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"ticket_id","engineer_id","delivery_manager_id"},
     *             @OA\Property(property="ticket_id", type="integer", example=1),
     *             @OA\Property(property="engineer_id", type="integer", example=2),
     *             @OA\Property(property="delivery_manager_id", type="integer", example=3)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Assignment completed successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Ticket assigned successfully"),
     *             @OA\Property(property="ticket", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_code", type="string"),
     *                 @OA\Property(property="assigned_engineer_id", type="integer"),
     *                 @OA\Property(property="delivery_manager_id", type="integer"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="assignedEngineer", type="object"),
     *                 @OA\Property(property="deliveryManager", type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=400, description="Invalid user roles or ticket already assigned"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only admin can assign"),
     *     @OA\Response(response=404, description="Ticket, Engineer, or Delivery Manager not found"),
     *     @OA\Response(response=422, description="Validation failed")
     * )
     */
    public function assignTicket(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if user is admin
            if (!$user->isAdmin()) {
                return response()->json([
                    'message' => 'Forbidden: Only admins can assign tickets',
                ], 403);
            }

            // Validate input
            $validated = $request->validate([
                'ticket_id' => 'required|integer|exists:tickets,id',
                'engineer_id' => 'required|integer|exists:users,id',
                'delivery_manager_id' => 'required|integer|exists:users,id',
            ]);

            $ticket = Ticket::findOrFail($validated['ticket_id']);
            $engineer = User::findOrFail($validated['engineer_id']);
            $deliveryManager = User::findOrFail($validated['delivery_manager_id']);

            // Verify roles
            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Invalid assignment: Selected user is not an engineer',
                    'user_id' => $engineer->id,
                    'role' => $engineer->role,
                ], 400);
            }

            if (!$deliveryManager->isDeliveryManager()) {
                return response()->json([
                    'message' => 'Invalid assignment: Selected user is not a delivery manager',
                    'user_id' => $deliveryManager->id,
                    'role' => $deliveryManager->role,
                ], 400);
            }

            // Check if ticket is already assigned
            if ($ticket->assigned_engineer_id || $ticket->delivery_manager_id) {
                return response()->json([
                    'message' => 'Ticket is already assigned',
                    'current_engineer_id' => $ticket->assigned_engineer_id,
                    'current_delivery_manager_id' => $ticket->delivery_manager_id,
                ], 400);
            }

            // Assign to ticket
            $ticket->update([
                'assigned_engineer_id' => $engineer->id,
                'delivery_manager_id' => $deliveryManager->id,
                'status' => 'REVIEW_PENDING',
            ]);

            // Create inactive chat
            $ticket->chat()->firstOrCreate(
                ['ticket_id' => $ticket->id],
                ['is_active' => false]
            );

            $ticket->load(['assignedEngineer', 'deliveryManager', 'client']);

            return response()->json([
                'message' => 'Ticket assigned successfully',
                'ticket' => $ticket,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to assign ticket',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/admin/tickets/{id}/reassign",
     *     summary="Reassign engineer and/or delivery manager",
     *     description="Update engineer and/or delivery manager assignment on an existing ticket. Only admins can perform this action.",
     *     tags={"Admin Assignment"},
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
     *             @OA\Property(property="engineer_id", type="integer", example=2, nullable=true),
     *             @OA\Property(property="delivery_manager_id", type="integer", example=3, nullable=true)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Reassignment completed successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="ticket", type="object")
     *         )
     *     ),
     *     @OA\Response(response=400, description="Invalid user roles or no changes provided"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only admin can reassign"),
     *     @OA\Response(response=404, description="Ticket or User not found"),
     *     @OA\Response(response=422, description="Validation failed")
     * )
     */
    

    public function reassignTicket(Request $request, Ticket $ticket): JsonResponse
{
    try {
        $user = $request->user();

        // ✅ Admin check
        if (!$user->isAdmin()) {
            return response()->json([
                'message' => 'Forbidden: Only admins can reassign tickets',
            ], 403);
        }

        // ✅ Validation (nullable fields)
        $validated = $request->validate([
            'engineer_id' => 'nullable|integer|exists:users,id',
            'delivery_manager_id' => 'nullable|integer|exists:users,id',
        ]);

        // ✅ Ensure at least one field is provided
        if (
            empty($validated['engineer_id'] ?? null) &&
            empty($validated['delivery_manager_id'] ?? null)
        ) {
            return response()->json([
                'message' => 'At least one assignment must be provided',
            ], 400);
        }

        $updateData = [];

        // 🔁 Engineer reassignment
        if (!empty($validated['engineer_id'])) {
            $engineer = User::find($validated['engineer_id']);

            if (!$engineer || !$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Invalid assignment: Selected user is not an engineer',
                    'user_id' => $validated['engineer_id'],
                ], 400);
            }

            // Skip if same engineer
            if ($ticket->assigned_engineer_id !== $engineer->id) {
                $updateData['assigned_engineer_id'] = $engineer->id;
            }
        }

        // 🔁 Delivery manager reassignment
        if (!empty($validated['delivery_manager_id'])) {
            $manager = User::find($validated['delivery_manager_id']);

            if (!$manager || !$manager->isDeliveryManager()) {
                return response()->json([
                    'message' => 'Invalid assignment: Selected user is not a delivery manager',
                    'user_id' => $validated['delivery_manager_id'],
                ], 400);
            }

            // Skip if same manager
            if ($ticket->delivery_manager_id !== $manager->id) {
                $updateData['delivery_manager_id'] = $manager->id;
            }
        }

        // ✅ Nothing changed
        if (empty($updateData)) {
            return response()->json([
                'message' => 'No changes detected. Ticket already assigned to these users.',
            ], 400);
        }

        // ✅ Update ticket
        $ticket->update($updateData);

        $ticket->load(['assignedEngineer', 'deliveryManager', 'client']);

        return response()->json([
            'message' => 'Ticket reassigned successfully',
            'updated_fields' => array_keys($updateData),
            'ticket' => $ticket,
        ], 200);

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'message' => 'Validation failed',
            'errors' => $e->errors(),
        ], 422);
    } catch (\Exception $e) {
        return response()->json([
            'message' => 'Failed to reassign ticket',
            'error' => $e->getMessage(),
        ], 400);
    }
}


    /**
     * @OA\Post(
     *     path="/api/admin/tasks/assign",
     *     summary="Assign task to engineer",
     *     description="Manually assign or reassign a task to an engineer. Only admins can perform this action.",
     *     tags={"Admin Assignment"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"task_id","engineer_id"},
     *             @OA\Property(property="task_id", type="integer", example=1),
     *             @OA\Property(property="engineer_id", type="integer", example=2)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Task assigned successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="task", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="ticket_id", type="integer"),
     *                 @OA\Property(property="assigned_to", type="integer"),
     *                 @OA\Property(property="title", type="string"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="assignee", type="object")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=400, description="Invalid user role"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only admin can assign"),
     *     @OA\Response(response=404, description="Task or Engineer not found"),
     *     @OA\Response(response=422, description="Validation failed")
     * )
     */
    public function assignTask(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if user is admin
            if (!$user->isAdmin()) {
                return response()->json([
                    'message' => 'Forbidden: Only admins can assign tasks',
                ], 403);
            }

            // Validate input
            $validated = $request->validate([
                'task_id' => 'required|integer|exists:tasks,id',
                'engineer_id' => 'required|integer|exists:users,id',
            ]);

            $task = Task::findOrFail($validated['task_id']);
            $engineer = User::findOrFail($validated['engineer_id']);

            // Verify engineer role
            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Invalid assignment: Selected user is not an engineer',
                    'user_id' => $engineer->id,
                    'role' => $engineer->role,
                ], 400);
            }

            // Assign task
            $task->update([
                'assigned_to' => $engineer->id,
            ]);

            $task->load('assignee');

            return response()->json([
                'message' => 'Task assigned successfully',
                'task' => $task,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to assign task',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/admin/available-engineers",
     *     summary="Get list of available engineers",
     *     description="Get all engineers who can be assigned to tickets. Only admins can access this.",
     *     tags={"Admin Assignment"},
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
     *         description="Engineers retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="engineers", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="email", type="string"),
     *                     @OA\Property(property="role", type="string"),
     *                     @OA\Property(property="assigned_tickets_count", type="integer"),
     *                     @OA\Property(property="active_tasks_count", type="integer")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="current_page", type="integer"),
     *                 @OA\Property(property="total", type="integer")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only admin can access")
     * )
     */
    public function getAvailableEngineers(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if user is admin
            if (!$user->isAdmin()) {
                return response()->json([
                    'message' => 'Forbidden: Only admins can access this',
                ], 403);
            }

            $engineers = User::where('role', 'ENGINEER')
                ->withCount('assignedTickets')
                ->withCount(['assignedTasks' => function ($query) {
                    $query->whereIn('status', ['PENDING', 'IN_PROGRESS']);
                }])
                ->paginate(15);

            // Format response
            $engineerList = $engineers->map(function ($engineer) {
                return [
                    'id' => $engineer->id,
                    'name' => $engineer->name,
                    'email' => $engineer->email,
                    'role' => $engineer->role,
                    'assigned_tickets_count' => $engineer->assigned_tickets_count,
                    'active_tasks_count' => $engineer->assigned_tasks_count,
                ];
            });

            return response()->json([
                'message' => 'Engineers retrieved successfully',
                'engineers' => $engineerList,
                'meta' => [
                    'current_page' => $engineers->currentPage(),
                    'total' => $engineers->total(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve engineers',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/admin/available-delivery-managers",
     *     summary="Get list of available delivery managers",
     *     description="Get all delivery managers who can be assigned to tickets. Only admins can access this.",
     *     tags={"Admin Assignment"},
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
     *         description="Delivery managers retrieved successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="delivery_managers", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="name", type="string"),
     *                     @OA\Property(property="email", type="string"),
     *                     @OA\Property(property="role", type="string"),
     *                     @OA\Property(property="assigned_tickets_count", type="integer")
     *                 )
     *             ),
     *             @OA\Property(property="meta", type="object",
     *                 @OA\Property(property="current_page", type="integer"),
     *                 @OA\Property(property="total", type="integer")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=403, description="Forbidden - Only admin can access")
     * )
     */
    public function getAvailableDeliveryManagers(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Check if user is admin
            if (!$user->isAdmin()) {
                return response()->json([
                    'message' => 'Forbidden: Only admins can access this',
                ], 403);
            }

            $managers = User::where('role', 'DELIVERY_MANAGER')
                ->withCount('managedTickets')
                ->paginate(15);

            // Format response
            $managerList = $managers->map(function ($manager) {
                return [
                    'id' => $manager->id,
                    'name' => $manager->name,
                    'email' => $manager->email,
                    'role' => $manager->role,
                    'assigned_tickets_count' => $manager->$manager->managed_tickets_count,
                ];
            });

            return response()->json([
                'message' => 'Delivery managers retrieved successfully',
                'delivery_managers' => $managerList,
                'meta' => [
                    'current_page' => $managers->currentPage(),
                    'total' => $managers->total(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve delivery managers',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
