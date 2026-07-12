<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Task\ListTasksRequest;
use App\Http\Requests\Task\StoreTaskRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskController extends Controller
{
    public function index(ListTasksRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $user = $request->user();

        $query = Task::query()
            ->with('user')
            ->when(! $user->isAdmin(), fn ($builder) => $builder->where('user_id', $user->id))
            ->when(
                isset($validated['search']),
                fn ($builder) => $builder->where(function ($searchQuery) use ($validated) {
                    $searchQuery
                        ->where('title', 'like', '%'.$validated['search'].'%')
                        ->orWhere('description', 'like', '%'.$validated['search'].'%');
                }),
            )
            ->when(
                isset($validated['status']),
                fn ($builder) => $builder->where('status', $validated['status']),
            );

        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortDir = $validated['sort_dir'] ?? 'desc';

        $tasks = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($validated['per_page'] ?? 10);

        return TaskResource::collection($tasks);
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = Task::query()->create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        $task->load('user');

        return (new TaskResource($task))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Task $task): TaskResource
    {
        $this->authorize('view', $task);

        $task->load('user');

        return new TaskResource($task);
    }

    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $task->update($request->validated());
        $task->load('user');

        return new TaskResource($task);
    }

    public function destroy(Task $task): JsonResponse
    {
        $this->authorize('delete', $task);

        $task->delete();

        return response()->json([
            'message' => 'Task deleted successfully.',
        ]);
    }
}
