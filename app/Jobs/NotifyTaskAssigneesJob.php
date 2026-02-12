<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class NotifyTaskAssigneesJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param int   $projectId       The project that was just created.
     * @param array $notificationMap Map of task_id => [user_ids] to notify.
     */
    public function __construct(
        public int $projectId,
        public array $notificationMap,
    ) {
        // Guarantee this job only runs after the DB transaction commits.
        // Prevents the "job queries DB before rows exist" race condition.
        $this->afterCommit();
    }

    /**
     * Process notifications for each task's assignees.
     *
     * In a real app, this would send emails/push notifications.
     * For now, we log the intent so we can verify it works.
     */
    public function handle(): void
    {
        foreach ($this->notificationMap as $taskId => $userIds) {
            Log::info('Notify assignees', [
                'project_id' => $this->projectId,
                'task_id'    => $taskId,
                'user_ids'   => $userIds,
            ]);

            // Future: Mail::to($users)->send(new TaskAssignedMail($task));
        }
    }
}
