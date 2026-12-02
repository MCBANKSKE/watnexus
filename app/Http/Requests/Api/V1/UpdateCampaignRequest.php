<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Referenced records must belong to the API key's company.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->attributes->get('company')?->id;
        $owned = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $companyId);

        return [
            'name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'message_template_id' => ['nullable', 'integer', $owned('message_templates')],
            'phone_number_id' => ['nullable', 'integer', $owned('whatsapp_phone_numbers')],
            'template_variables' => ['nullable', 'array', 'max:20'],
            'template_variables.*' => ['nullable', 'string', 'max:1024'],
            'header_media_url' => ['nullable', 'url', 'max:2048'],
            'button_params' => ['nullable', 'array', 'max:3'],
            'button_params.*' => ['string', 'max:255'],
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['integer', $owned('contacts')],
            'contact_list_ids' => ['nullable', 'array'],
            'contact_list_ids.*' => ['integer', $owned('contact_lists')],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
            'settings' => ['nullable', 'array'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
