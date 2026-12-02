<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SendTemplateMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'min:6', 'max:20'],
            'template' => ['required', 'string', 'max:512'],
            'language' => ['nullable', 'string', 'max:10'],
            'variables' => ['nullable', 'array', 'max:20'],
            'variables.*' => ['nullable', 'string', 'max:1024'],
            'header_variables' => ['nullable', 'array', 'max:1'],
            'header_variables.*' => ['string', 'max:60'],
            'header_media_url' => ['nullable', 'url', 'max:2048'],
            'button_params' => ['nullable', 'array', 'max:3'],
            'button_params.*' => ['string', 'max:255'],
            'components' => ['nullable', 'array'],
            'name' => ['nullable', 'string', 'max:255'],
            'phone_number_id' => ['nullable', 'string', 'max:64'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
