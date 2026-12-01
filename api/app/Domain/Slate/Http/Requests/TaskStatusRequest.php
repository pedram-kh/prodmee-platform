<?php

namespace App\Domain\Slate\Http\Requests;

use App\Domain\Slate\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move a task from one status to another (compare-and-set on `from`, CH-010). */
final class TaskStatusRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', Rule::in(Task::STATUSES)],
            'to' => ['required', 'string', Rule::in(Task::STATUSES)],
        ];
    }
}
