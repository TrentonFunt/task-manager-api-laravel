<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreProjectRequest extends FormRequest
{
    /**
     * Any authenticated user can create a project.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for POST /api/projects.
     *
     * Payload shape:
     * {
     *   "name": "Q1 Launch",
     *   "description": "Marketing push",
     *   "tasks": [
     *     {
     *       "title": "Design landing page",
     *       "priority": "high",
     *       "assignee_user_ids": [2, 3],
     *       "labels": ["design", "frontend"]
     *     }
     *   ]
     * }
     */
    public function rules(): array
    {
        return [
            // ── Project fields ──────────────────────────
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',

            // ── Tasks array ─────────────────────────────
            'tasks'              => 'required|array|min:1|max:20',
            'tasks.*.title'      => 'required|string|max:255',
            'tasks.*.description'=> 'nullable|string|max:1000',
            'tasks.*.due_at'     => 'nullable|date|after:today',
            'tasks.*.priority'   => 'required|in:low,medium,high',

            // ── Assignees per task ──────────────────────
            'tasks.*.assignee_user_ids'   => 'nullable|array|max:10',
            'tasks.*.assignee_user_ids.*' => 'integer|exists:users,id',

            // ── Labels per task ─────────────────────────
            'tasks.*.labels'   => 'nullable|array|max:10',
            'tasks.*.labels.*' => 'string|max:50',
        ];
    }

    /**
     * Custom error messages for clearer feedback.
     */
    public function messages(): array
    {
        return [
            'tasks.min'                            => 'A project must have at least 1 task.',
            'tasks.max'                            => 'A project can have at most 20 tasks.',
            'tasks.*.priority.in'                  => 'Task priority must be low, medium, or high.',
            'tasks.*.assignee_user_ids.*.exists'   => 'Assignee user ID :input does not exist.',
            'tasks.*.due_at.after'                 => 'Due date must be in the future.',
        ];
    }

    /**
     * Return validation errors in the project's standard JSON format.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'ok'    => false,
                'error' => [
                    'code'    => 'VALIDATION_ERROR',
                    'message' => 'The given data was invalid.',
                    'details' => $validator->errors(),
                ],
            ], 422)
        );
    }
}
