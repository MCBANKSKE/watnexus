<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** "Conversation history": every chat with who replied and who it's assigned to. */
class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only('search', 'status', 'replied_by', 'assigned_to');
        $company = $request->attributes->get('company');

        $rows = Conversation::query()
            ->with('contact:id,name,phone', 'whatsappPhoneNumber:id,display_name,phone_number', 'assignedUser:id,name')
            ->addSelect(['conversations.*', 'last_replied_by' => User::query()->select('users.name')
                ->join('messages', 'messages.sender_id', '=', 'users.id')
                ->whereColumn('messages.conversation_id', 'conversations.id')
                ->where('messages.direction', 'outbound')
                ->orderByDesc('messages.created_at')->orderByDesc('messages.id')
                ->limit(1)])
            ->when($filters['search'] ?? null, function (Builder $q, $s) {
                $digits = preg_replace('/\D/', '', $s);
                $q->where(fn ($w) => $w->where('last_message', 'like', "%{$s}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$s}%")->when($digits !== '', fn ($c) => $c->orWhere('phone', 'like', "%{$digits}%"))));
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['assigned_to'] ?? null, fn ($q, $u) => $q->where('assigned_to', $u))
            ->when($filters['replied_by'] ?? null, fn ($q, $u) => $q->whereIn('conversations.id', Message::withoutGlobalScopes()->select('conversation_id')->where('direction', 'outbound')->where('sender_id', $u)))
            ->orderByDesc('last_message_at')
            ->paginate(25)->withQueryString()
            ->through(fn (Conversation $c) => [
                'id' => $c->id,
                'contact' => $c->contact?->name ?: ($c->contact ? '+'.$c->contact->phone : '—'),
                'phone' => $c->contact?->name ? '+'.$c->contact->phone : null,
                'number' => $c->whatsappPhoneNumber?->label,
                'last_message' => $c->last_message,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'status' => $c->status,
                'last_replied_by' => $c->last_replied_by,
                'assigned_to' => $c->assignedUser?->name,
                'unread' => (int) $c->unread_count,
            ]);

        return Inertia::render('History', [
            'conversations' => $rows,
            'filters' => $filters,
            'team' => $company?->users()->orderBy('name')->get(['users.id', 'users.name'])->map(fn ($u) => ['value' => $u->id, 'label' => $u->name]) ?? [],
        ]);
    }
}
