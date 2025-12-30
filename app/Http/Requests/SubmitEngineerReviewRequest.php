<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitEngineerReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isEngineer();
    }

    public function rules(): array
    {
        return [
            'ticket_id' => 'required|exists:tickets,id',
            'root_cause' => 'required|string|min:20',
            'fix_plan' => 'required|string|min:20',
            'estimated_hours' => 'required|integer|min:1',
        ];
    }
}
