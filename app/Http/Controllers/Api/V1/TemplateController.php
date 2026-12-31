<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\StoreTemplateRequest;
use App\Models\MessageTemplate;
use App\Services\WhatsApp\Templates\SubmitTemplateService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class TemplateController extends ApiController
{
    /**
     * List the company's WhatsApp message templates.
     */
    public function index(Request $request)
    {
        return ApiResponse::data(
            $this->company($request)->messageTemplates()->get()
        );
    }

    /**
     * Create a template as a local draft.
     */
    public function store(StoreTemplateRequest $request)
    {
        $data = $request->validated();

        $template = $this->company($request)->messageTemplates()->create([
            'name' => $data['name'],
            'language' => $data['language'],
            'category' => $data['category'],
            'body' => $data['body'],
            'header' => $data['header'] ?? null,
            'footer' => $data['footer'] ?? null,
            'buttons' => $data['buttons'] ?? null,
            'variables' => $data['variables'] ?? null,
            'status' => 'draft',
        ]);

        return ApiResponse::data(
            $template,
            'Template created as draft.',
            201
        );
    }

    /**
     * Change a draft (or rejected) template before it is (re)submitted.
     * Only the fields sent are changed.
     */
    public function update(StoreTemplateRequest $request, MessageTemplate $template)
    {
        if ($template->company_id !== $this->company($request)->id) {
            return ApiResponse::error('Template not found.', 404);
        }
        if (! in_array($template->status, ['draft', 'rejected'], true)) {
            return ApiResponse::error('Only draft or rejected templates can be changed (this one is '.$template->status.').', 422);
        }

        $data = $request->validated();
        $template->update(array_intersect_key($data, array_flip(['language', 'category', 'body', 'header', 'footer', 'buttons', 'variables'])) + [
            // A rejected template is a draft again once it is changed.
            'status' => 'draft',
            'rejection_reason' => null,
        ]);

        return ApiResponse::data($template->fresh(), 'Template updated.');
    }

    /**
     * Submit a draft (or rejected) template to Meta for review. A document,
     * image or video header gets its sample uploaded to Meta first.
     */
    public function submit(Request $request, MessageTemplate $template, SubmitTemplateService $submit)
    {
        if ($template->company_id !== $this->company($request)->id) {
            return ApiResponse::error('Template not found.', 404);
        }
        if (! in_array($template->status, ['draft', 'rejected'], true)) {
            return ApiResponse::error('Only draft or rejected templates can be submitted (this one is '.$template->status.').', 422);
        }

        try {
            $template = $submit->handle($template);
        } catch (\RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::data($template->fresh(), 'Template submitted to Meta for review.');
    }

    /**
     * Show a single template that belongs to the company.
     */
    public function show(Request $request, MessageTemplate $template)
    {
        if ($template->company_id !== $this->company($request)->id) {
            return ApiResponse::error('Template not found.', 404);
        }

        return ApiResponse::data($template);
    }
}
