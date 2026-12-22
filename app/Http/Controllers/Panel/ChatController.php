<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Api\Mobile\InboxController;
use App\Http\Controllers\Api\Mobile\MobileController;
use App\Models\Call;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\WhatsApp\Calling\CallService;
use App\Services\WhatsApp\Coexistence\CoexistenceSyncService;
use App\Support\ApiResponse;
use App\Support\Countries;
use App\Support\Realtime\Live;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The shared WhatsApp inbox in the browser. The JSON endpoints are the same
 * ones the mobile app uses (InboxController); this adds the page itself, the
 * customer details panel, opting out, old-chat sync and calls in the timeline.
 */
class ChatController extends InboxController
{
    public function screen(Request $request)
    {
        $templates = MessageTemplate::query()
            ->where('status', 'approved')->where('category', '!=', 'authentication')->orderBy('name')->get()
            ->map(fn (MessageTemplate $t) => [
                'id' => $t->id, 'name' => $t->name, 'language' => $t->language, 'category' => $t->category,
                'body' => $t->bodyText(), 'variables' => $t->bodyPlaceholderCount(),
            ])->values();

        return Inertia::render('Chat', [
            'numbers' => $this->inbox->numbers()->map(fn ($n) => MobileController::number($n))->values(),
            'templates' => $templates,
            'countries' => collect(Countries::options())->map(fn ($label, $iso) => ['value' => $iso, 'label' => $label])->values(),
            'syncable' => $request->user()->canManageCompany()
                ? WhatsAppPhoneNumber::query()->orderByDesc('is_default')->get()
                    ->filter(fn ($n) => CoexistenceSyncService::isCoexistence($n))
                    ->map(fn ($n) => ['id' => $n->id, 'label' => $n->label])->values()
                : [],
            'initial' => $request->integer('conversation') ?: null,
            'live' => Live::enabled(),
        ]);
    }

    /** One chat, plus what the call button needs. */
    public function show(Conversation $conversation)
    {
        $response = parent::show($conversation);
        $data = $response->getData(true)['data'];
        $number = $conversation->whatsappPhoneNumber;
        $permission = $conversation->contact?->metadata['call_permission'] ?? null;

        $data['calling'] = [
            'enabled' => (bool) ($number?->metadata['calling_enabled'] ?? false),
            'allowed' => $permission && ($permission['response'] ?? null) === 'accept'
                && ($permission['permanent'] || ! $permission['expires_at'] || now()->lt($permission['expires_at'])),
        ];

        return ApiResponse::data($data);
    }

    /** Messages with the calls of the same period merged in. */
    public function messages(Request $request, Conversation $conversation)
    {
        $payload = parent::messages($request, $conversation)->getData(true)['data'];
        $items = collect($payload['items']);

        $from = $payload['has_more'] ? $items->first()['created_at'] ?? null : null;
        $until = $request->integer('before') ? $items->last()['created_at'] ?? null : null;

        $payload['calls'] = Call::query()
            ->where('conversation_id', $conversation->id)
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($until, fn ($q) => $q->where('created_at', '<=', $until))
            ->orderBy('created_at')
            ->get()
            ->map(fn (Call $c) => $c->summary())
            ->values();

        return ApiResponse::data($payload);
    }

    /** Facts about the customer for the details panel. */
    public function details(Conversation $conversation)
    {
        $contact = $conversation->contact()->withTrashed()->first();
        $messages = Message::query()->where('conversation_id', $conversation->id);
        $country = $contact ? Countries::detect($contact->phone) : null;

        return ApiResponse::data([
            'contact' => MobileController::contact($contact),
            'country' => $country ? trim($country['emoji'].' '.$country['name']) : null,
            'lists' => $contact ? $contact->contactLists()->pluck('name')->all() : [],
            'first_contact' => (clone $messages)->min('created_at'),
            'total' => (clone $messages)->count(),
            'received' => (clone $messages)->where('direction', 'inbound')->count(),
            'sent' => (clone $messages)->where('direction', 'outbound')->count(),
            'failed' => (clone $messages)->where('status', 'failed')->count(),
            'last_inbound' => (clone $messages)->where('direction', 'inbound')->max('created_at'),
            'campaigns' => $contact ? $contact->campaigns()->count() : 0,
            'calls' => Call::query()->where('conversation_id', $conversation->id)->count(),
            'files' => (clone $messages)->whereIn('type', ['image', 'video', 'audio', 'document', 'sticker'])->latest('id')->limit(9)->get()
                ->map(fn ($m) => MobileController::message($m))->values(),
        ]);
    }

    /** Opt the customer out of (or back into) messages from this company. */
    public function toggleBlocked(Conversation $conversation)
    {
        $contact = $conversation->contact;
        abort_unless($contact, 404);

        $contact->update(['status' => $contact->status === 'blocked' ? 'active' : 'blocked']);

        return ApiResponse::data(MobileController::contact($contact), $contact->status === 'blocked'
            ? 'Contact opted out — campaigns will skip them'
            : 'Contact can receive messages again');
    }

    public function syncOldChats(Request $request, CoexistenceSyncService $sync)
    {
        abort_unless($request->user()->canManageCompany(), 403);

        $number = WhatsAppPhoneNumber::query()->findOrFail($request->integer('number'));
        abort_unless(CoexistenceSyncService::isCoexistence($number), 422, 'This number is not linked to the WhatsApp Business app.');

        return ApiResponse::data($sync->syncOldChats($number));
    }

    /** Ask the customer to allow calls from the business. */
    public function requestCallPermission(Request $request, Conversation $conversation, CallService $calls)
    {
        return $this->attempt(
            fn () => MobileController::message($this->inbox->queue($conversation, $calls->permissionRequestAttributes(), $request->user()->id)),
            'Call request sent.'
        );
    }
}
