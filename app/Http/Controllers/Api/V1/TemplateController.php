<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\StoreTemplateRequest;
use App\Models\MessageTemplate;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\OutboundMessageService;
use App\Services\WhatsApp\Templates\SubmitTemplateService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use RuntimeException;

class TemplateController extends ApiController
{
    /**
     * List the company's WhatsApp message templates.
     */
    public function index(Request $request, OutboundMessageService $outbound)
    {
        $sender = $this->sender($request, $outbound);
        $accounts = $this->accounts($request);

        return ApiResponse::data(
            $this->company($request)->messageTemplates()->get()
                ->map(fn (MessageTemplate $t) => $this->present($t, $sender, $accounts))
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

        $changes = array_intersect_key($request->validated(), array_flip(['language', 'category', 'body', 'header', 'footer', 'buttons', 'variables']));
        if (! $changes) {
            // Nothing to change: keep a rejected template's reason from Meta.
            return ApiResponse::error('Send at least one field to change (language, category, body, header, footer, buttons or variables).', 422);
        }
        $template->update($changes + [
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
        // phone_number_id (optional) submits to the business account that
        // number belongs to; otherwise to the company's first connected one.
        $number = null;
        $account = null;
        if ($request->filled('phone_number_id')) {
            $number = $this->findNumber($request, (string) $request->input('phone_number_id'));
            if (! $number) {
                return ApiResponse::error('The requested phone number is not connected to your account.', 422);
            }
            $account = $number->whatsappAccount;
        }
        $account ??= WhatsAppAccount::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->company($request)->id)
            ->where('status', 'connected')
            ->first();

        $status = $template->statusForAccount($account?->id);
        if (! in_array($status, ['draft', 'rejected', 'missing'], true)) {
            return ApiResponse::error('Only draft or rejected templates can be submitted (on this business account it is '.$status.').', 422);
        }

        try {
            $template = $submit->handle($template, $account);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::data(
            $this->present($template->fresh(), $number, $this->accounts($request)),
            'Template submitted to Meta for review.'
        );
    }

    /**
     * Show a single template that belongs to the company.
     */
    public function show(Request $request, MessageTemplate $template, OutboundMessageService $outbound)
    {
        if ($template->company_id !== $this->company($request)->id) {
            return ApiResponse::error('Template not found.', 404);
        }

        return ApiResponse::data($this->present($template, $this->sender($request, $outbound), $this->accounts($request)));
    }

    /**
     * The number messages would go from: ?phone_number_id, else this key's
     * sending number. Null when the company has none connected.
     */
    protected function sender(Request $request, OutboundMessageService $outbound): ?WhatsAppPhoneNumber
    {
        try {
            return $outbound->resolveSender($this->company($request), $request->query('phone_number_id'), $this->apiKey($request));
        } catch (RuntimeException) {
            return null;
        }
    }

    protected function findNumber(Request $request, string $id): ?WhatsAppPhoneNumber
    {
        return WhatsAppPhoneNumber::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->company($request)->id)
            ->where('status', 'connected')
            ->where(fn ($q) => $q->where('id', is_numeric($id) ? (int) $id : 0)->orWhere('phone_number_id', $id))
            ->first();
    }

    /** @return Collection<int, WhatsAppAccount> */
    protected function accounts(Request $request)
    {
        return WhatsAppAccount::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $this->company($request)->id)
            ->get(['id', 'name', 'business_account_id'])
            ->keyBy('id');
    }

    /**
     * The template plus where it lives at Meta: its status on each business
     * account, and "status_for_sender", its status for the number messages
     * would go from ("missing" when that number's business account doesn't
     * have it).
     *
     * @return array<string, mixed>
     */
    protected function present(MessageTemplate $template, ?WhatsAppPhoneNumber $sender, $accounts): array
    {
        return $template->toArray() + [
            'business_accounts' => collect($template->accountStatuses())
                ->map(fn ($a, $id) => [
                    'id' => $id,
                    'business_account_id' => $accounts->get($id)?->business_account_id,
                    'name' => $accounts->get($id)?->name,
                    'status' => $a['status'],
                ])->values(),
            'sender' => $sender?->phone_number_id,
            'status_for_sender' => $sender ? $template->statusFor($sender) : $template->status,
        ];
    }
}
