<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Requests\UpdateTaskStatusRequest;
use App\Models\Task;
use App\Models\Ticket;
use App\Services\AuthorizationService;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(
        private AuthorizationService $authorizationService,
        private TicketService $ticketService,
    ) {}

    /**
     * @OA\Get(
     *     path="/api/tasks/ticket/{ticket_id}",
     *     summary="List ticket tasks",
     *     description="Get all tasks for a specific ticket.",
     *     tags={"Tasks"},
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
     *         description="Tasks fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tasks", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="ticket_id", type="integer"),
     *                     @OA\Property(property="assigned_to", type="integer"),
     *                     @OA\Property(property="title", type="string"),
     *                     @OA\Property(property="description", type="string"),
     *                     @OA\Property(property="status", type="string", enum={"PENDING","IN_PROGRESS","COMPLETED"}),
     *                     @OA\Property(property="assignee", type="object"),
     *                     @OA\Property(property="created_at", type="string", format="date-time")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=404, description="Ticket not found")
     * )
     */
    public function list(Request $request, Ticket $ticket): JsonResponse
    {
        try {
            if (!$this->authorizationService->canViewTicket($request->user(), $ticket)) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }

            $tasks = $ticket->tasks()->with('assignee')->get();

            return response()->json([
                'tasks' => $tasks,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch tasks',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Post(
     *     path="/api/engineer/tasks/update-status",
     *     summary="Update task status",
     *     description="Update task status to PENDING, IN_PROGRESS, or COMPLETED. When all tasks are completed, ticket status changes to QA_IN_PROGRESS.",
     *     tags={"Tasks"},
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"task_id","status"},
     *             @OA\Property(property="task_id", type="integer", example=1),
     *             @OA\Property(property="status", type="string", enum={"PENDING","IN_PROGRESS","COMPLETED"}, example="IN_PROGRESS")
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Task updated successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string", example="Task updated successfully"),
     *             @OA\Property(property="task", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="status", type="string"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time")
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only assigned engineer can update"),
     *     @OA\Response(response=404, description="Task not found")
     * )
     */
    public function updateStatus(UpdateTaskStatusRequest $request): JsonResponse
    {
        try {
            $task = Task::findOrFail($request->task_id);
            $engineer = $request->user();
            $ticket = $task->ticket;

            // Verify authorization
            if (!$this->authorizationService->canUpdateTaskStatus($engineer, $ticket)) {
                return response()->json([
                    'message' => 'Forbidden: Only assigned engineer can update tasks',
                ], 403);
            }

            // Update task status
            $task->status = TaskStatus::tryFrom($request->status);
            $task->save();

            // Check if all tasks are completed
            if ($request->status === 'COMPLETED' && $ticket->allTasksCompleted()) {
                $this->ticketService->moveToQA($ticket);
            }

            return response()->json([
                'message' => 'Task updated successfully',
                'task' => $task,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update task',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/engineer/tasks",
     *     summary="Get engineer tasks",
     *     description="List all tasks assigned to the current engineer.",
     *     tags={"Tasks"},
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
     *         description="Tasks fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tasks", type="object")
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only engineers can access")
     * )
     */
    public function getMyTasks(Request $request): JsonResponse
    {
        try {
            $engineer = $request->user();

            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Forbidden: Only engineers can access this',
                ], 403);
            }

            $tasks = Task::where('assigned_to', $engineer->id)
                ->with(['ticket', 'assignee'])
                ->paginate(15);

            return response()->json([
                'tasks' => $tasks,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch tasks',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * @OA\Get(
     *     path="/api/engineer/tasks/pending",
     *     summary="Get pending engineer tasks",
     *     description="List all pending and in-progress tasks assigned to the current engineer.",
     *     tags={"Tasks"},
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Pending tasks fetched successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="tasks", type="array",
     *                 @OA\Items(type="object",
     *                     @OA\Property(property="id", type="integer"),
     *                     @OA\Property(property="title", type="string"),
     *                     @OA\Property(property="status", type="string"),
     *                     @OA\Property(property="ticket", type="object")
     *                 )
     *             )
     *         )
     *     ),
     *     @OA\Response(response=403, description="Forbidden - Only engineers can access")
     * )
     */
    public function getPendingTasks(Request $request): JsonResponse
    {
        try {
            $engineer = $request->user();

            if (!$engineer->isEngineer()) {
                return response()->json([
                    'message' => 'Forbidden: Only engineers can access this',
                ], 403);
            }

            $tasks = Task::where('assigned_to', $engineer->id)
                ->where('status', '!=', 'COMPLETED')
                ->with(['ticket', 'assignee'])
                ->get();

            return response()->json([
                'tasks' => $tasks,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to fetch pending tasks',
                'error' => $e->getMessage(),
            ], 400);
        }
    }
}
