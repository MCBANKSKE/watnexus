<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Conversation;
use App\Services\WhatsApp\Calling\CallService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/**
 * WhatsApp voice calls in the browser: the call log, plus the JSON the
 * call bar uses to ring, answer, place and end calls.
 */
class CallController extends Controller
{
    public function __construct(protected CallService $calls) {}

    public function index(Request $request)
    {
        $filter = $request->string('filter')->toString() ?: 'all';

        $page = Call::query()
            ->with(['contact', 'whatsappPhoneNumber', 'answeredBy:id,name', 'startedBy:id,name'])
            ->when($filter === 'missed', fn ($q) => $q->whereIn('status', ['missed']))
            ->when($filter === 'inbound', fn ($q) => $q->where('direction', 'inbound'))
            ->when($filter === 'outbound', fn ($q) => $q->where('direction', 'outbound'))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereHas('contact', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $s).'%')))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Call $c) => $c->summary());

        $numbers = \App\Models\WhatsAppPhoneNumber::query()->get();

        return Inertia::render('Calls/Index', [
            'calls' => $page,
            'filters' => ['filter' => $filter, 'search' => $request->string('search')->toString()],
            'stats' => [
                'today' => Call::query()->where('created_at', '>=', now()->startOfDay())->count(),
                'missed' => Call::query()->where('status', 'missed')->where('created_at', '>=', now()->subWeek())->count(),
                'talk_minutes' => (int) round(Call::query()->where('created_at', '>=', now()->subMonth())->sum('duration') / 60),
            ],
            'calling_enabled' => $numbers->contains(fn ($n) => (bool) ($n->metadata['calling_enabled'] ?? false)),
            'has_numbers' => $numbers->isNotEmpty(),
        ]);
    }

    /** Calls ringing or in progress (for browsers without websockets). */
    public function active()
    {
        return ApiResponse::data(
            Call::query()->whereIn('status', Call::LIVE)->where('created_at', '>=', now()->subMinutes(30))->latest()->get()
                ->map(fn (Call $c) => $c->summary())->values()
        );
    }

    /** The customer's WebRTC offer, to build the answer in the browser. */
    public function offer(Call $call)
    {
        abort_unless($call->direction === 'inbound' && $call->status === 'ringing', 410, 'This call has ended.');

        return ApiResponse::data(['sdp' => $call->offer_sdp]);
    }

    /** Meta's answer to our outgoing call, once the customer's phone rings. */
    public function answer(Call $call)
    {
        return ApiResponse::data(['status' => $call->status, 'sdp' => $call->answer_sdp, 'call' => $call->summary()]);
    }

    public function accept(Request $request, Call $call)
    {
        $data = $request->validate(['sdp' => ['required', 'string', 'max:20000']]);

        try {
            return ApiResponse::data($this->calls->accept($call, $request->user(), $data['sdp'])->summary(), 'Call connected.');
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 409);
        }
    }

    public function reject(Call $call)
    {
        $this->calls->reject($call);

        return ApiResponse::data($call->fresh()->summary(), 'Call declined.');
    }

    public function hangUp(Call $call)
    {
        $this->calls->hangUp($call);

        return ApiResponse::data($call->fresh()->summary(), 'Call ended.');
    }

    public function start(Request $request, Conversation $conversation)
    {
        $data = $request->validate(['sdp' => ['required', 'string', 'max:20000']]);

        try {
            return ApiResponse::data($this->calls->start($conversation, $request->user(), $data['sdp'])->summary(), 'Calling…', 201);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }
}
