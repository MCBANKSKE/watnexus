<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Services\Messaging\InboxService;
use App\Services\Messaging\OutboundMessageService;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use App\Support\ApiResponse;
use App\Support\Countries;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The shared WhatsApp inbox for the mobile app: chats from every number in
 * one list, or filtered to one number.
 */
class InboxController extends MobileController
{
    public function __construct(protected InboxService $inbox) {}

    /**
     * The company's WhatsApp numbers, for the number filter.
     */
    public function numbers()
    {
        return ApiResponse::data($this->inbox->numbers()->map(fn ($n) => static::number($n))->values());
    }

    /**
     * GET /conversations?number=ID&filter=open|unread|pending|closed|all&search=
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'number' => ['nullable', 'integer'],
            'filter' => ['nullable', Rule::in(InboxService::FILTERS)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $numberId = isset($data['number']) ? (int) $data['number'] : null;

        $page = $this->inbox
            ->conversations($numberId, $data['filter'] ?? 'all', $data['search'] ?? '')
            ->paginate(30, ['*'], 'page', $this->page($request));

        return $this->paginated($page, fn ($c) => static::conversation($c), [
            'counts' => $this->inbox->counts($numberId),
        ]);
    }

    /**
     * One chat with its reply-window state.
     */
    public function show(Conversation $conversation)
    {
        $conversation->load(['contact' => fn ($q) => $q->withTrashed(), 'whatsappPhoneNumber']);
        $closes = $this->inbox->windowClosesAt($conversation);
        $number = $conversation->whatsappPhoneNumber;

        return ApiResponse::data(array_merge(static::conversation($conversation), [
            'window_closes_at' => $closes?->toIso8601String(),
            'can_reply' => $closes !== null,
            'customer_has_written' => Message::query()->where('conversation_id', $conversation->id)->where('direction', 'inbound')->exists(),
            'on_business_app' => $number !== null && CoexistenceSyncService::isCoexistence($number),
        ]));
    }

    /**
     * Messages, newest page first; pass `before` (a message id) to load older.
     */
    public function messages(Request $request, Conversation $conversation)
    {
        $before = $request->integer('before') ?: null;

        $messages = Message::query()
            ->where('conversation_id', $conversation->id)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->with(['messageTemplate:id,name', 'sender:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(51)
            ->get();

        $hasMore = $messages->count() > 50;

        return ApiResponse::data([
            'items' => $messages->take(50)->reverse()->values()->map(fn ($m) => static::message($m)),
            'has_more' => $hasMore,
        ]);
    }

    public function read(Conversation $conversation)
    {
        $this->inbox->markRead($conversation);

        return ApiResponse::message('Marked as read.');
    }

    public function update(Request $request, Conversation $conversation)
    {
        $data = $request->validate(['status' => ['required', Rule::in(InboxService::STATUSES)]]);
        $conversation->update(['status' => $data['status']]);

        return ApiResponse::data(static::conversation($conversation->load('contact', 'whatsappPhoneNumber')), 'Status updated.');
    }

    /**
     * Free-text reply (inside the 24-hour window).
     */
    public function reply(Request $request, Conversation $conversation)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4096']]);

        return $this->attempt(
            fn () => static::message($this->inbox->sendText($conversation, $data['body'], $request->user()->id)->load('sender:id,name')),
            'Message queued.'
        );
    }

    /**
     * Send a photo, video, voice note or document with an optional caption.
     */
    public function sendMedia(Request $request, Conversation $conversation)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:16384'],
            'caption' => ['nullable', 'string', 'max:1024'],
        ], [], ['file' => 'file']);

        return $this->attempt(
            fn () => collect($this->inbox->sendMedia($conversation, $data['file'], $data['caption'] ?? null, $request->user()->id))
                ->map(fn (Message $m) => static::message($m->load('sender:id,name')))
                ->values(),
            'File queued.'
        );
    }

    /**
     * Stream an attachment. Reached through the signed link in each
     * message (`media_url`), so images and players need no token.
     */
    public function media(Request $request, int $message, \App\Services\Messaging\MessageMediaService $media)
    {
        $record = Message::withoutGlobalScopes()->findOrFail($message);

        if (! $media->hasMedia($record)) {
            abort(404);
        }

        try {
            $path = $media->localPath($record);
        } catch (\Throwable $e) {
            return ApiResponse::error('This file is no longer available on WhatsApp.', 410);
        }

        if (! $path) {
            return $record->media_url ? redirect()->away($record->media_url) : abort(404);
        }

        return \Illuminate\Support\Facades\Storage::disk(\App\Services\Messaging\MessageMediaService::DISK)->response($path, $media->filename($record), [
            'Content-Type' => $media->mimeType($record) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    /**
     * Send an approved template (opens or restarts a chat).
     */
    public function sendTemplate(Request $request, Conversation $conversation)
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'variables' => ['nullable', 'array'],
            'variables.*' => ['nullable', 'string', 'max:1024'],
        ]);

        $template = MessageTemplate::query()->findOrFail($data['template_id']);

        return $this->attempt(
            fn () => static::message($this->inbox->sendTemplate($conversation, $template, $data['variables'] ?? [], $request->user()->id)->load('sender:id,name', 'messageTemplate:id,name')),
            'Template queued.'
        );
    }

    /**
     * Approved templates a chat can be started with.
     */
    public function templates()
    {
        $templates = MessageTemplate::query()
            ->where('status', 'approved')
            ->where('category', '!=', 'authentication')
            ->orderBy('name')
            ->get()
            ->map(fn (MessageTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'language' => $t->language,
                'category' => $t->category,
                'body' => $t->bodyText(),
                'variables' => $t->bodyPlaceholderCount(),
            ])
            ->values();

        return ApiResponse::data($templates);
    }

    /**
     * Open (or create) a chat with a saved contact or any WhatsApp number.
     */
    public function start(Request $request, OutboundMessageService $outbound)
    {
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:25', 'required_without:contact_id'],
            'country' => ['nullable', 'string', 'size:2'],
            'name' => ['nullable', 'string', 'max:255'],
            'number_id' => ['nullable', 'integer'],
        ]);

        $company = $this->company($request);

        try {
            $sender = $outbound->resolveSender($company, $data['number_id'] ?? null);

            if (! empty($data['contact_id'])) {
                $contact = Contact::query()->findOrFail($data['contact_id']);
            } else {
                $code = Countries::codeFor($data['country'] ?? '') ?? $company->dialCode();
                $contact = $outbound->contactFor($company, '+'.Phone::withCountry($data['phone'], $code), trim($data['name'] ?? '') ?: null);
            }
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        if ($contact->status === 'blocked') {
            return ApiResponse::error('This contact has opted out (blocked). Unblock them first.', 422);
        }

        $conversation = Conversation::query()->firstOrCreate(
            ['whatsapp_phone_number_id' => $sender->id, 'contact_id' => $contact->id],
            ['company_id' => $company->id, 'status' => 'open']
        );

        return ApiResponse::data(static::conversation($conversation->load('contact', 'whatsappPhoneNumber')), 'Chat ready.');
    }
}
