<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTaskStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isEngineer();
    }

    public function rules(): array
    {
        return [
            'task_id' => 'required|exists:tasks,id',
            'status' => 'required|in:PENDING,IN_PROGRESS,COMPLETED',
        ];
    }
}
