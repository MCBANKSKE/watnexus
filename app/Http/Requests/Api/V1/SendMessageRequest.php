<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'min:6', 'max:20'],
            'message' => ['required', 'string', 'max:4096'],
            'name' => ['nullable', 'string', 'max:255'],
            'wa_id' => ['nullable', 'string', 'max:32'],
            'preview_url' => ['nullable', 'boolean'],
            'phone_number_id' => ['nullable', 'string', 'max:64'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
