# Agent Implementation Rules

These rules must be followed by any AI code generator.

1. Do not introduce features outside this system design.
2. Follow Laravel 12.x conventions only.
3. Use FormRequest for validation.
4. Use DB::transaction for multi-table writes.
5. Use Redis for cache and queue.
6. Ensure jobs are dispatched after DB commit.
7. Keep controllers thin.
8. Keep responses structured and consistent.
9. Do not over-engineer.
10. All logic must be explainable in an interview.

If unsure, ask before generating code.
