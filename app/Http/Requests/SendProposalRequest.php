<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isDeliveryManager();
    }

    public function rules(): array
    {
        return [
            'ticket_id' => 'required|exists:tickets,id',
            'final_amount' => 'required|numeric|min:0.01',
        ];
    }
}
