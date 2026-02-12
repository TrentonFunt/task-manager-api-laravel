<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Jobs\NotifyTaskAssigneesJob;
use App\Models\Label;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class ProjectController extends Controller
{
    /*
    |----------------------------------------------------------------------
    | Cache Key Strategy (from docs/caching-strategy.md)
    |----------------------------------------------------------------------
    |
    | List:   projects:list:{userId}:{page}:{search}   TTL = 60s
    | Detail: projects:detail:{projectId}               TTL = 300s
    |
    | On create → flush all list keys for the user (prefix scan)
    | On detail → cache per project ID
    |
    */

    /**
     * GET /api/projects?search=&page=
     *
     * Returns the authenticated user's projects (paginated).
     * Supports optional ?search= filter on project name.
     * Results are cached in Redis with a short TTL.
     */
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $search = $request->query('search', '');
        $page   = $request->query('page', 1);

        // Build a unique cache key per user + page + search combo
        $cacheKey = "projects:list:{$userId}:{$page}:" . md5($search);

        $projects = Cache::remember($cacheKey, 60, function () use ($userId, $search) {
            $query = Project::where('owner_user_id', $userId)
                ->select(['id', 'name', 'description', 'status', 'created_at'])
                ->latest();

            // Apply search filter if provided
            if ($search !== '') {
                $query->where('name', 'like', '%' . $search . '%');
            }

            return $query->paginate(15);
        });

        return response()->json([
            'ok'   => true,
            'data' => $projects,
        ]);
    }

    /**
     * GET /api/projects/{project}
     *
     * Returns a single project with its tasks (including labels & assignees).
     * Cached separately per project ID with a longer TTL.
     */
    public function show(Request $request, Project $project)
    {
        // Ensure the user owns this project
        if ($project->owner_user_id !== $request->user()->id) {
            return response()->json([
                'ok'    => false,
                'error' => [
                    'code'    => 'FORBIDDEN',
                    'message' => 'You do not own this project.',
                ],
            ], 403);
        }

        $cacheKey = "projects:detail:{$project->id}";

        $data = Cache::remember($cacheKey, 300, function () use ($project) {
            // Load tasks with their assignees and labels in one query
            $project->load(['tasks.assignees:id,name,email', 'tasks.labels:id,name']);

            return $project->only(['id', 'name', 'description', 'status', 'created_at'])
                + ['tasks' => $project->tasks->map(function ($task) {
                    return [
                        'id'        => $task->id,
                        'title'     => $task->title,
                        'description' => $task->description,
                        'priority'  => $task->priority,
                        'status'    => $task->status,
                        'due_at'    => $task->due_at?->toDateTimeString(),
                        'assignees' => $task->assignees->map->only(['id', 'name', 'email']),
                        'labels'    => $task->labels->pluck('name'),
                    ];
                })];
        });

        return response()->json([
            'ok'   => true,
            'data' => $data,
        ]);
    }

    /**
     * POST /api/projects — Hero Endpoint
     *
     * Creates a project with nested tasks, assignees, labels,
     * and an activity log — all inside a single DB transaction.
     */
    public function store(StoreProjectRequest $request)
    {
        $validated = $request->validated();
        $userId    = $request->user()->id;

        // Collect task_id => [user_ids] for the notification job
        $notificationMap = [];

        try {
            $project = DB::transaction(function () use ($validated, $userId, &$notificationMap) {

                // ── 1. Create the project ──────────────────────
                $project = Project::create([
                    'owner_user_id' => $userId,
                    'name'          => $validated['name'],
                    'description'   => $validated['description'] ?? null,
                ]);

                // ── 2. Create tasks + sync pivots ──────────────
                foreach ($validated['tasks'] as $taskData) {
                    $task = $project->tasks()->create([
                        'title'       => $taskData['title'],
                        'description' => $taskData['description'] ?? null,
                        'due_at'      => $taskData['due_at'] ?? null,
                        'priority'    => $taskData['priority'],
                    ]);

                    // ── 2a. Sync assignees (pivot: task_assignees) ──
                    $assigneeIds = $taskData['assignee_user_ids'] ?? [];
                    if (! empty($assigneeIds)) {
                        $task->assignees()->attach($assigneeIds);

                        // Build notification map for the job
                        $notificationMap[$task->id] = $assigneeIds;
                    }

                    // ── 2b. Resolve labels and sync (pivot: task_labels) ──
                    $labelNames = $taskData['labels'] ?? [];
                    if (! empty($labelNames)) {
                        $labelIds = collect($labelNames)->map(function ($name) {
                            // Find existing label or create a new one
                            return Label::firstOrCreate(['name' => strtolower(trim($name))])->id;
                        });

                        $task->labels()->attach($labelIds);
                    }
                }

                // ── 3. Write activity log ──────────────────────
                ProjectActivityLog::create([
                    'project_id'    => $project->id,
                    'actor_user_id' => $userId,
                    'action'        => 'project_created',
                    'metadata_json' => [
                        'task_count'    => count($validated['tasks']),
                        'project_name'  => $validated['name'],
                    ],
                ]);

                return $project;
            });

            // ── 4. Dispatch notification job AFTER commit ──
            // The job has afterCommit() as a safety net,
            // but dispatching outside the transaction is the primary guarantee.
            if (! empty($notificationMap)) {
                NotifyTaskAssigneesJob::dispatch($project->id, $notificationMap);
            }

            // ── 5. Invalidate cache ────────────────────────
            // Flush all list cache keys for this user (any page/search combo)
            $this->flushUserProjectListCache($userId);

            // ── 6. Return success response ─────────────────
            return response()->json([
                'ok'   => true,
                'data' => [
                    'project_id' => $project->id,
                    'task_ids'   => $project->tasks()->pluck('id')->toArray(),
                ],
            ], 201);

        } catch (\Throwable $e) {
            // Transaction auto-rolled back. Return structured error.
            report($e); // Log to storage/logs for debugging

            return response()->json([
                'ok'    => false,
                'error' => [
                    'code'    => 'INTERNAL_ERROR',
                    'message' => 'Failed to create project. Please try again.',
                ],
            ], 500);
        }
    }

    // ──────────────────────────────────────────────
    // Cache Helpers
    // ──────────────────────────────────────────────

    /**
     * Flush all "projects:list:{userId}:*" keys from Redis.
     *
     * Since list keys vary by page + search, we scan for the prefix
     * and delete all matching keys in one sweep.
     */
    private function flushUserProjectListCache(int $userId): void
    {
        $prefix = config('database.redis.options.prefix', '');
        $pattern = "{$prefix}projects:list:{$userId}:*";

        $cursor = null;
        do {
            [$cursor, $keys] = Redis::scan($cursor ?? 0, 'MATCH', $pattern, 'COUNT', 100);
            if (! empty($keys)) {
                // Keys from SCAN include the prefix, strip it for Cache::forget
                foreach ($keys as $key) {
                    $cacheKey = str_replace($prefix, '', $key);
                    Cache::forget($cacheKey);
                }
            }
        } while ($cursor != 0);
    }
}
