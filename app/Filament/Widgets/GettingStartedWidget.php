<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Models\ApiKey;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Filament\Resources\Contacts\ContactResource;
use App\Support\MetaBilling;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

/**
 * Onboarding checklist on the company dashboard.
 */
class GettingStartedWidget extends Widget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->canManageCompany();
    }

    protected string $view = 'filament.admin.widgets.getting-started';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    protected function getViewData(): array
    {
        $steps = [
            [
                'title' => 'Connect a WhatsApp number',
                'description' => 'Sign in with Facebook or scan a QR code with the WhatsApp Business app.',
                'done' => WhatsAppPhoneNumber::query()->where('status', 'connected')->exists(),
                'url' => route('whatsapp.connect'),
                'action' => 'Connect WhatsApp',
            ],
            [
                'key' => 'payment',
                'title' => 'Add a payment method in WhatsApp Manager',
                'description' => 'Meta bills your WhatsApp account directly for campaigns and OTPs. Without a card they fail; replies still work.',
                'done' => MetaBilling::paymentMethodLikelyAdded(),
                'url' => config('whatsapp_pricing.billing_url'),
                'external' => true,
                'action' => 'Open Meta billing',
                'help' => route('docs.show', 'whatsapp-costs'),
            ],
            [
                'title' => 'Get a message template approved',
                'description' => 'Bulk messages and OTPs use templates reviewed by Meta.',
                'done' => MessageTemplate::query()->where('status', 'approved')->exists(),
                'url' => MessageTemplateResource::getUrl('index'),
                'action' => 'Templates',
            ],
            [
                'title' => 'Add your contacts',
                'description' => 'Import a CSV or add contacts and group them in lists.',
                'done' => Contact::query()->exists(),
                'url' => ContactResource::getUrl('index'),
                'action' => 'Contacts',
            ],
            [
                'title' => 'Invite your team',
                'description' => 'Add staff as admins or agents so everyone replies from one number — each reply shows who sent it.',
                'done' => ($company = auth()->user()?->activeCompany())
                    && ($company->users()->count() > 1 || \App\Models\TeamInvitation::query()->where('company_id', $company->id)->exists()),
                'url' => \App\Filament\Pages\Team::urlIfRegistered(),
                'action' => 'Invite people',
            ],
            [
                'title' => 'Send your first bulk campaign',
                'description' => 'Personalise a template and send it to a list.',
                'done' => Campaign::query()->whereIn('status', ['running', 'completed'])->exists(),
                'url' => CampaignResource::getUrl('create'),
                'action' => 'New campaign',
            ],
            [
                'title' => 'Integrate with your system',
                'description' => 'Create an API key to send OTPs and notifications from your app.',
                'done' => ApiKey::query()->exists(),
                'url' => ApiKeyResource::getUrl('index'),
                'action' => 'API keys',
            ],
        ];

        // A step whose page isn't registered (e.g. a stale component cache) is left out, not a 500.
        $steps = array_values(array_filter($steps, fn (array $step) => $step['url'] !== null));

        return [
            'paymentProblems' => MetaBilling::recentPaymentFailures(),
            'billingUrl' => config('whatsapp_pricing.billing_url'),
            'steps' => $steps,
            'completed' => collect($steps)->where('done', true)->count(),
        ];
    }

    public function confirmPaymentMethod(): void
    {
        MetaBilling::confirmPaymentMethod();

        Notification::make()->title('Thanks! Payment method marked as added')->success()->send();
    }
}
