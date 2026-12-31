<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreTemplateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // PUT /templates/{id}: change only what is sent; the name stays.
        if ($this->isMethod('put')) {
            return array_map(
                fn (array $rules) => array_values(array_map(fn ($r) => $r === 'required' ? 'sometimes' : $r, $rules)),
                array_diff_key($this->createRules(), ['name' => true])
            );
        }

        return $this->createRules();
    }

    /** @return array<string, mixed> */
    protected function createRules(): array
    {
        return [
            'name' => ['required', 'string', 'regex:/^[a-z0-9_]+$/i', 'max:255'],
            'language' => ['required', 'string', 'size:2'],
            'category' => ['required', 'string', 'in:authentication,utility,marketing'],
            'body' => ['required', 'string', 'max:4096'],
            'header' => ['nullable', 'array'],
            'header.type' => ['nullable', 'string', 'in:text,document,image,video'],
            'header.text' => ['nullable', 'required_if:header.type,text', 'string', 'max:60'],
            // Sample file Meta reviews a media header with (optional for documents).
            'header.url' => ['nullable', 'url:https', 'max:2000'],
            'footer' => ['nullable', 'string', 'max:1024'],
            'buttons' => ['nullable', 'array'],
            'variables' => ['nullable', 'array'],
        ];
    }
}
