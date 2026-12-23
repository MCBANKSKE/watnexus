<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\MessageTemplate;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Campaign\SendCampaignService;
use App\Services\Contacts\ContactImportService;
use App\Services\Messaging\TemplateComponentBuilder;
use App\Support\MetaBilling;
use App\Support\WhatsAppPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only('search', 'status');

        return Inertia::render('Campaigns/Index', [
            'campaigns' => Campaign::query()->with('messageTemplate:id,name')
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->latest()->paginate(20)->withQueryString()
                ->through(fn (Campaign $c) => static::row($c)),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return Inertia::render('Campaigns/Form', ['campaign' => null] + $this->formOptions());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $campaign = Campaign::create(collect($data)->except('lists', 'contacts')->all() + ['created_by' => $request->user()->id]);
        $this->syncAudience($campaign, $data);

        return redirect()->route('app.campaigns.show', $campaign)->with('success', 'Campaign saved');
    }

    public function show(Request $request, Campaign $campaign)
    {
        $filters = $request->only('search', 'status');
        $campaign->load('messageTemplate', 'contactLists:id,name', 'whatsappPhoneNumber');

        $recipients = $campaign->contacts()
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('campaign_contact.status', $s))
            ->when($filters['search'] ?? null, function ($q, $s) {
                $digits = preg_replace('/\D/', '', $s);
                $q->where(fn ($w) => $w->where('contacts.name', 'like', "%{$s}%")->when($digits !== '', fn ($w) => $w->orWhere('contacts.phone', 'like', "%{$digits}%")));
            })
            ->orderBy('contacts.name')
            ->paginate(25)->withQueryString()
            ->through(fn (Contact $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'phone' => '+'.$c->phone,
                'status' => $c->pivot->status,
                'sent_at' => $c->pivot->sent_at,
                'delivered_at' => $c->pivot->delivered_at,
                'read_at' => $c->pivot->read_at,
                'error' => $c->pivot->error_message,
            ]);

        return Inertia::render('Campaigns/Show', [
            'campaign' => static::row($campaign, true),
            'recipients' => $recipients,
            'filters' => $filters,
            'sendNote' => $campaign->canBeSent() ? $this->estimateText($campaign->messageTemplate, $campaign->contactLists->pluck('id')->all(), $campaign->contacts()->pluck('contacts.id')->all()) : null,
        ]);
    }

    public function edit(Campaign $campaign)
    {
        if (! $campaign->canBeSent()) {
            return redirect()->route('app.campaigns.show', $campaign);
        }

        $campaign->load('contactLists:id', 'contacts:id,name,phone');

        return Inertia::render('Campaigns/Form', ['campaign' => static::row($campaign, true) + [
            'list_ids' => $campaign->contactLists->pluck('id'),
            'contact_options' => $campaign->contacts->map(fn ($c) => ['id' => $c->id, 'label' => static::contactLabel($c)]),
        ]] + $this->formOptions());
    }

    public function update(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->canBeSent(), 403, 'This campaign has already been sent.');
        $data = $this->validated($request);
        $campaign->update(collect($data)->except('lists', 'contacts')->all());
        $this->syncAudience($campaign, $data);

        return redirect()->route('app.campaigns.show', $campaign)->with('success', 'Campaign saved');
    }

    public function destroy(Campaign $campaign)
    {
        abort_if($campaign->isRunning(), 403, 'A campaign that is sending cannot be deleted.');
        $campaign->delete();

        return redirect()->route('app.campaigns.index')->with('success', 'Campaign deleted');
    }

    public function send(Campaign $campaign, SendCampaignService $sender)
    {
        try {
            $sender->handle($campaign);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Campaign not sent: '.$e->getMessage());
        }

        return back()->with('success', 'Campaign is sending. Delivery stats update live.');
    }

    public function cancelSchedule(Campaign $campaign)
    {
        abort_unless($campaign->isScheduled(), 422);
        $campaign->update(['status' => 'draft', 'scheduled_at' => null]);

        return back()->with('success', 'Schedule cancelled — the campaign is a draft again');
    }

    public function duplicate(Request $request, Campaign $campaign)
    {
        $copy = $campaign->replicate(['status', 'started_at', 'completed_at', 'scheduled_at', 'total_recipients', 'queued_count', 'sent_count', 'delivered_count', 'read_count', 'failed_count']);
        $copy->name = $campaign->name.' (copy)';
        $copy->status = 'draft';
        $copy->created_by = $request->user()->id;
        $copy->save();
        $copy->contactLists()->sync($campaign->contactLists()->pluck('contact_lists.id'));

        return redirect()->route('app.campaigns.edit', $copy)->with('success', 'Campaign duplicated');
    }

    /** Live stats for the campaign page (polled while sending). */
    public function stats(Campaign $campaign)
    {
        return response()->json(['data' => static::row($campaign->fresh())]);
    }

    /**
     * Upload an Excel/CSV file of customers (name + phone) straight from the campaign form.
     * The rows become contacts in a new list, which the form then selects as the audience.
     */
    public function audienceUpload(Request $request, ContactImportService $importer)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', ContactImportService::EXTENSIONS)],
        ], ['file.extensions' => 'Upload an Excel (.xlsx) or CSV file. Old .xls files: open in Excel and "Save as" Excel Workbook (.xlsx).']);

        $company = $request->attributes->get('company');
        $file = $request->file('file');
        $base = trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'Upload';

        $list = ContactList::query()->create([
            'company_id' => $company->id,
            'created_by' => $request->user()->id,
            'name' => Str::limit($base, 60, '').' · '.now()->format('j M H:i'),
        ]);

        try {
            $result = $importer->importUpload($company, $file, $list, $company->dialCode());
        } catch (RuntimeException $e) {
            $list->delete();

            return response()->json(['message' => $e->getMessage()], 422);
        }

        $count = $list->contacts()->count();

        if ($count === 0) {
            $list->delete();

            return response()->json([
                'message' => 'No valid phone numbers found. The file needs a "Phone" column (and ideally a "Name" column). '.implode(' ', array_slice($result['errors'], 0, 3)),
            ], 422);
        }

        return response()->json([
            'list' => ['id' => $list->id, 'name' => $list->name, 'count' => $count],
            'named' => $list->contacts()->whereNotNull('name')->where('name', '!=', '')->count(),
            'skipped' => $result['skipped'],
            'errors' => array_slice($result['errors'], 0, 5),
        ]);
    }

    /** Meta cost estimate for the form. */
    public function estimate(Request $request)
    {
        $template = MessageTemplate::query()->find($request->integer('template_id'));

        return response()->json(['data' => $this->estimateText($template, (array) $request->input('lists', []), (array) $request->input('contacts', []))]);
    }

    public function contactSearch(Request $request)
    {
        $s = (string) $request->query('search', '');
        $digits = preg_replace('/\D/', '', $s);

        return response()->json(Contact::query()->where('status', 'active')
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%"))))
            ->orderBy('name')->limit(25)->get()
            ->map(fn (Contact $c) => ['id' => $c->id, 'label' => static::contactLabel($c)]));
    }

    // ------------------------------------------------------------------

    protected function estimateText(?MessageTemplate $template, array $lists, array $contacts): ?array
    {
        $estimate = WhatsAppPricing::estimateAudience($template, $lists, $contacts);

        return [
            'recipients' => $estimate['messages'] ?? 0,
            'summary' => WhatsAppPricing::summary($estimate),
            'payment_method' => MetaBilling::paymentMethodLikelyAdded(),
            'billing_url' => config('whatsapp_pricing.billing_url'),
            'rates_url' => route('whatsapp-pricing'),
        ];
    }

    protected function formOptions(): array
    {
        return [
            'numbers' => WhatsAppPhoneNumber::query()->where('status', 'connected')->orderByDesc('is_default')->get()
                ->map(fn (WhatsAppPhoneNumber $n) => ['value' => $n->id, 'label' => $n->label]),
            'templates' => MessageTemplate::query()->where('status', 'approved')->where('category', '!=', 'authentication')->orderBy('name')->get()
                ->map(fn (MessageTemplate $t) => ['id' => $t->id, 'label' => "{$t->name} ({$t->language}, {$t->category})", 'body' => $t->bodyText(), 'variables' => $t->bodyPlaceholderCount()]),
            'lists' => ContactList::query()->withCount('contacts')->orderBy('name')->get()
                ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'count' => $l->contacts_count]),
            'tokens' => collect(TemplateComponentBuilder::TOKENS)->map(fn ($label, $token) => ['token' => $token, 'label' => $label])->values(),
        ];
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'whatsapp_phone_number_id' => ['nullable', Rule::exists('whatsapp_phone_numbers', 'id')->where('company_id', $request->attributes->get('company')?->id)],
            'message_template_id' => ['required', Rule::exists('message_templates', 'id')->where('company_id', $request->attributes->get('company')?->id)->where('status', 'approved')],
            'template_variables' => ['nullable', 'array', 'max:20'],
            'template_variables.*' => ['required', 'string', 'max:1024'],
            'header_media_url' => ['nullable', 'url', 'max:2000'],
            'button_param' => ['nullable', 'string', 'max:255'],
            'lists' => ['nullable', 'array'],
            'lists.*' => ['integer'],
            'contacts' => ['nullable', 'array', 'max:5000'],
            'contacts.*' => ['integer'],
            'scheduled_at' => ['nullable', 'date', 'after:-5 minutes'],
        ], [], ['message_template_id' => 'template', 'template_variables.*' => 'variable']);

        if (empty($data['lists']) && empty($data['contacts'])) {
            throw ValidationException::withMessages(['lists' => 'Choose at least one contact list or contact.']);
        }

        $data['settings'] = array_filter([
            'header_media_url' => $data['header_media_url'] ?? null,
            'button_params' => filled($data['button_param'] ?? null) ? [$data['button_param']] : null,
        ]);
        $data['template_variables'] = array_values($data['template_variables'] ?? []);
        $data['status'] = ! empty($data['scheduled_at']) ? 'scheduled' : 'draft';
        unset($data['header_media_url'], $data['button_param']);

        return $data;
    }

    protected function syncAudience(Campaign $campaign, array $data): void
    {
        $campaign->contactLists()->sync(ContactList::query()->whereKey($data['lists'] ?? [])->pluck('id'));
        $campaign->contacts()->sync(Contact::query()->whereKey($data['contacts'] ?? [])->pluck('id'));
    }

    protected static function contactLabel(Contact $c): string
    {
        return $c->name ? "{$c->name} (+{$c->phone})" : '+'.$c->phone;
    }

    public static function row(Campaign $c, bool $full = false): array
    {
        $pct = fn ($n) => $c->total_recipients ? (int) round($n / $c->total_recipients * 100) : 0;

        return [
            'id' => $c->id,
            'name' => $c->name,
            'status' => $c->status,
            'template' => $c->relationLoaded('messageTemplate') ? $c->messageTemplate?->name : null,
            'scheduled_at' => $c->scheduled_at?->toIso8601String(),
            'started_at' => $c->started_at?->toIso8601String(),
            'completed_at' => $c->completed_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
            'total' => (int) $c->total_recipients,
            'queued' => (int) $c->queued_count,
            'sent' => (int) $c->sent_count,
            'delivered' => (int) $c->delivered_count,
            'read' => (int) $c->read_count,
            'failed' => (int) $c->failed_count,
            'delivered_pct' => $pct($c->delivered_count),
            'read_pct' => $pct($c->read_count),
            'can_send' => $c->canBeSent(),
        ] + ($full ? [
            'description' => $c->description,
            'message_template_id' => $c->message_template_id,
            'template_body' => $c->messageTemplate?->bodyText(),
            'whatsapp_phone_number_id' => $c->whatsapp_phone_number_id,
            'number' => $c->relationLoaded('whatsappPhoneNumber') ? $c->whatsappPhoneNumber?->label : null,
            'template_variables' => $c->template_variables ?? [],
            'header_media_url' => $c->settings['header_media_url'] ?? null,
            'button_param' => $c->settings['button_params'][0] ?? null,
            'lists' => $c->relationLoaded('contactLists') ? $c->contactLists->map->only('id', 'name') : [],
        ] : []);
    }
}
