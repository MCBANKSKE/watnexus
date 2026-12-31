<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\SendMessageMediaRequest;
use App\Http\Requests\Api\V1\SendMessageRequest;
use App\Http\Requests\Api\V1\SendTemplateMessageRequest;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Messaging\OutboundMessageService;
use App\Services\Messaging\TemplateComponentBuilder;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class MessageController extends ApiController
{
    public function __construct(
        protected OutboundMessageService $outbound
    ) {}

    /**
     * Queue a free-form text message.
     *
     * WhatsApp only delivers free-form messages within 24 hours of the
     * customer's last message; otherwise use /messages/send-template.
     */
    public function store(SendMessageRequest $request)
    {
        $data = $request->validated();

        return $this->queue($request, $data, [
            'type' => 'text',
            'body' => $data['message'],
            'metadata' => array_filter([
                'preview_url' => (bool) ($data['preview_url'] ?? false),
                'reference' => $data['reference'] ?? null,
            ]),
        ]);
    }

    /**
     * Queue a media message sent from a public URL.
     */
    public function storeMedia(SendMessageMediaRequest $request)
    {
        $data = $request->validated();

        return $this->queue($request, $data, [
            'type' => $data['type'],
            'body' => $data['caption'] ?? null,
            'media_url' => $data['media_url'],
            'media_type' => $data['type'],
            'media_filename' => $data['filename'] ?? null,
            'metadata' => array_filter(['reference' => $data['reference'] ?? null]),
        ]);
    }

    /**
     * Queue an approved template message (works outside the 24h window).
     */
    public function storeTemplate(SendTemplateMessageRequest $request, TemplateComponentBuilder $builder)
    {
        $data = $request->validated();
        $company = $this->company($request);

        try {
            $sender = $this->outbound->resolveSender($company, $data['phone_number_id'] ?? null, $this->apiKey($request));
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        // Templates live on a WhatsApp Business Account, so the template must
        // be approved on the account the sending number belongs to.
        $candidates = MessageTemplate::query()
            ->where('name', $data['template'])
            ->when($data['language'] ?? null, fn ($q, $lang) => $q->where('language', $lang))
            ->where('status', 'approved')
            ->get();
        $template = $candidates->first(fn (MessageTemplate $t) => $t->statusFor($sender) === 'approved');

        if (! $template) {
            if ($candidates->isNotEmpty()) {
                return ApiResponse::error(
                    "Template \"{$data['template']}\" is approved on another WhatsApp Business Account, not the one {$sender->phone_number} belongs to, "
                    .'so WhatsApp would reject this message. Submit the template for this number (POST /templates/{id}/submit with phone_number_id) '
                    .'or send from a number on the account where it is approved.',
                    422,
                    ['template' => ['not_approved_for_sender']]
                );
            }

            return ApiResponse::error("Approved template \"{$data['template']}\" not found.", 404);
        }

        try {
            $components = $data['components'] ?? $builder->build(
                $template,
                $data['variables'] ?? [],
                $data['header_variables'] ?? [],
                $data['header_media_url'] ?? null,
                $data['button_params'] ?? [],
            );
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        $variables = array_values($data['variables'] ?? []);
        $body = preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            fn ($m) => $variables[(int) $m[1] - 1] ?? $m[0],
            $template->bodyText()
        );

        return $this->queue($request, $data, [
            'type' => 'template',
            'message_template_id' => $template->id,
            'body' => $body,
            'metadata' => array_filter([
                'template_components' => $components,
                'reference' => $data['reference'] ?? null,
            ]),
        ], $sender);
    }

    /**
     * Show a message (with status history) belonging to the company.
     */
    public function show(Request $request, Message $message)
    {
        if ($message->company_id !== $this->company($request)->id) {
            return ApiResponse::error('Message not found.', 404);
        }

        return ApiResponse::data($this->present($message->load(['contact', 'statuses'])));
    }

    /**
     * @param  array<string, mixed>  $data  Validated request data.
     * @param  array<string, mixed>  $attributes  Message attributes.
     */
    protected function queue(Request $request, array $data, array $attributes, ?WhatsAppPhoneNumber $sender = null)
    {
        $company = $this->company($request);

        try {
            $sender ??= $this->outbound->resolveSender($company, $data['phone_number_id'] ?? null, $this->apiKey($request));
            $contact = $this->outbound->contactFor($company, $data['to'], $data['name'] ?? null);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        // Respect opt-outs: a blocked contact asked not to be messaged (or replied STOP).
        if ($contact->status === 'blocked') {
            return ApiResponse::error(
                'This contact has opted out of WhatsApp messages (blocked), so nothing was sent.',
                422,
                ['to' => ['opted_out']]
            );
        }

        // Logged as sent through the API (by this key), not by a person.
        $key = $this->apiKey($request);
        $attributes['metadata'] = ($attributes['metadata'] ?? []) + ['api_key_id' => $key->id, 'api_key_name' => $key->name];

        $message = $this->outbound->queue($company, $sender, $contact, $attributes);

        return ApiResponse::data($this->present($message->fresh()), 'Message queued for delivery.', 202);
    }

    /**
     * Public representation of a message.
     *
     * @return array<string, mixed>
     */
    protected function present(Message $message): array
    {
        return [
            'id' => $message->id,
            'whatsapp_message_id' => $message->whatsapp_message_id,
            'to' => $message->contact?->phone,
            // The WhatsApp number the message goes out from.
            'from' => $message->whatsappPhoneNumber ? [
                'id' => $message->whatsappPhoneNumber->id,
                'phone_number_id' => $message->whatsappPhoneNumber->phone_number_id,
                'phone_number' => $message->whatsappPhoneNumber->phone_number,
                'display_name' => $message->whatsappPhoneNumber->display_name,
            ] : null,
            'type' => $message->type,
            'status' => $message->status,
            'body' => $message->body,
            'sent_by' => $message->sentBy(),
            'reference' => $message->metadata['reference'] ?? null,
            'error' => $message->error_message ? ['code' => $message->error_code, 'message' => $message->error_message] : null,
            'queued_at' => $message->queued_at?->toIso8601String(),
            'sent_at' => $message->sent_at?->toIso8601String(),
            'delivered_at' => $message->delivered_at?->toIso8601String(),
            'read_at' => $message->read_at?->toIso8601String(),
            'failed_at' => $message->failed_at?->toIso8601String(),
            'history' => $message->relationLoaded('statuses')
                ? $message->statuses->map(fn ($s) => ['status' => $s->status, 'at' => $s->occurred_at?->toIso8601String()])->values()
                : null,
        ];
    }
}
