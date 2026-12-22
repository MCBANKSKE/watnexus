<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\TeamInvitation;
use App\Models\WhatsAppPhoneNumber;
use App\Support\MetaBilling;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $company = $request->attributes->get('company');
        $today = now()->startOfDay();

        $stats = [
            'unread' => (int) Conversation::query()->sum('unread_count'),
            'open_chats' => Conversation::query()->where('status', 'open')->count(),
            'received_today' => Message::query()->where('direction', 'inbound')->where('created_at', '>=', $today)->count(),
            'sent_today' => Message::query()->where('direction', 'outbound')->where('created_at', '>=', $today)->count(),
            'contacts' => Contact::query()->count(),
            'failed_week' => Message::query()->where('direction', 'outbound')->where('status', 'failed')->where('created_at', '>=', now()->subWeek())->count(),
        ];

        // Messages per day for the last 14 days.
        $from = now()->subDays(13)->startOfDay();
        $rows = Message::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, direction, COUNT(*) as total')
            ->groupBy('day', 'direction')
            ->get();
        $chart = collect(range(0, 13))->map(function ($i) use ($from, $rows) {
            $day = $from->copy()->addDays($i)->toDateString();

            return [
                'day' => $day,
                'in' => (int) $rows->where('day', $day)->where('direction', 'inbound')->sum('total'),
                'out' => (int) $rows->where('day', $day)->where('direction', 'outbound')->sum('total'),
            ];
        });

        $recent = Conversation::query()
            ->with(['contact' => fn ($q) => $q->withTrashed(), 'whatsappPhoneNumber'])
            ->orderByDesc('last_message_at')
            ->limit(6)
            ->get()
            ->map(fn ($c) => \App\Http\Controllers\Api\Mobile\MobileController::conversation($c));

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'chart' => $chart,
            'recent' => $recent,
            'steps' => $user->canManageCompany() ? $this->steps($company) : null,
            'paymentProblems' => MetaBilling::recentPaymentFailures(),
            'billingUrl' => config('whatsapp_pricing.billing_url'),
        ]);
    }

    public function confirmPaymentMethod()
    {
        MetaBilling::confirmPaymentMethod();

        return back()->with('success', 'Thanks! Payment method marked as added');
    }

    protected function steps($company): array
    {
        return [
            [
                'title' => 'Connect a WhatsApp number',
                'description' => 'Sign in with Facebook or scan a QR code with the WhatsApp Business app.',
                'done' => WhatsAppPhoneNumber::query()->where('status', 'connected')->exists(),
                'url' => route('whatsapp.connect'), 'external' => true, 'action' => 'Connect WhatsApp',
            ],
            [
                'key' => 'payment',
                'title' => 'Add a payment method in WhatsApp Manager',
                'description' => 'Meta bills your WhatsApp account directly for campaigns and OTPs. Without a card they fail; replies still work.',
                'done' => MetaBilling::paymentMethodLikelyAdded(),
                'url' => config('whatsapp_pricing.billing_url'), 'external' => true, 'newTab' => true, 'action' => 'Open Meta billing',
                'help' => route('docs.show', 'whatsapp-costs'),
            ],
            [
                'title' => 'Get a message template approved',
                'description' => 'Bulk messages and OTPs use templates reviewed by Meta.',
                'done' => MessageTemplate::query()->where('status', 'approved')->exists(),
                'url' => route('app.templates.index'), 'action' => 'Templates',
            ],
            [
                'title' => 'Add your contacts',
                'description' => 'Import a CSV or add contacts and group them in lists.',
                'done' => Contact::query()->exists(),
                'url' => route('app.contacts.index'), 'action' => 'Contacts',
            ],
            [
                'title' => 'Invite your team',
                'description' => 'Add staff as admins or agents so everyone replies from one number — each reply shows who sent it.',
                'done' => $company && ($company->users()->count() > 1 || TeamInvitation::query()->where('company_id', $company->id)->exists()),
                'url' => route('app.team'), 'action' => 'Invite people',
            ],
            [
                'title' => 'Send your first bulk campaign',
                'description' => 'Personalise a template and send it to a list.',
                'done' => Campaign::query()->whereIn('status', ['running', 'completed'])->exists(),
                'url' => route('app.campaigns.create'), 'action' => 'New campaign',
            ],
            [
                'title' => 'Integrate with your system',
                'description' => 'Create an API key to send OTPs and notifications from your app.',
                'done' => ApiKey::query()->exists(),
                'url' => route('app.api-keys.index'), 'action' => 'API keys',
            ],
        ];
    }
}
