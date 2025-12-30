<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isClient();
    }

  public function rules(): array
{
    return [
        'name' => 'required|string|max:255',
        'email' => 'required|email',
        'mobile' => 'required|string|max:20',
        'projectName' => 'nullable|string|max:255',

        'issue' => 'required|string',
        'referenceLink' => 'nullable|string',
        'uploadedFile' => 'nullable|string',
        'termsAccepted' => 'required|boolean',

        'paymentStatus' => 'nullable|string',
        'paymentAmount' => 'nullable|numeric',
        'transactionId' => 'nullable|string',
        'paymentMode' => 'nullable|string',
    ];
}

}
