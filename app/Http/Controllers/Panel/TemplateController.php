<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\MessageTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsApp\Templates\DeleteTemplateService;
use App\Services\WhatsApp\Templates\SubmitTemplateService;
use App\Services\WhatsApp\Templates\SyncTemplatesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

class TemplateController extends Controller
{
    public const LANGUAGES = [
        'en' => 'English', 'en_US' => 'English (US)', 'en_GB' => 'English (UK)', 'sw' => 'Swahili', 'fr' => 'French',
        'es' => 'Spanish', 'pt_BR' => 'Portuguese (BR)', 'ar' => 'Arabic', 'hi' => 'Hindi', 'de' => 'German',
    ];

    public function index(Request $request)
    {
        $filters = $request->only('search', 'status', 'category');

        return Inertia::render('Templates/Index', [
            'templates' => MessageTemplate::query()
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('body', 'like', "%{$s}%")))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
                ->latest()->paginate(25)->withQueryString()
                ->through(fn (MessageTemplate $t) => static::row($t)),
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return Inertia::render('Templates/Form', ['template' => null, 'languages' => static::languageOptions()]);
    }

    public function store(Request $request)
    {
        $template = MessageTemplate::create($this->validated($request) + ['status' => 'draft']);

        return redirect()->route('app.templates.show', $template)->with('success', 'Template saved as a draft. Submit it to Meta for review.');
    }

    public function show(MessageTemplate $template)
    {
        return Inertia::render('Templates/Show', ['template' => static::row($template, true)]);
    }

    public function edit(MessageTemplate $template)
    {
        abort_unless($this->editable($template), 403, 'Only drafts and rejected templates can be edited.');

        return Inertia::render('Templates/Form', ['template' => static::row($template, true), 'languages' => static::languageOptions()]);
    }

    public function update(Request $request, MessageTemplate $template)
    {
        abort_unless($this->editable($template), 403, 'Only drafts and rejected templates can be edited.');
        $data = $this->validated($request);
        // The form edits text headers only: keep a document, image or video
        // header made through the API when the header field is left empty.
        if (! $data['header'] && is_array($template->header) && in_array(strtolower((string) ($template->header['type'] ?? '')), ['document', 'image', 'video'], true)) {
            $data['header'] = $template->header;
        }
        $template->update($data);

        return redirect()->route('app.templates.show', $template)->with('success', 'Template saved');
    }

    public function destroy(MessageTemplate $template, DeleteTemplateService $delete)
    {
        if ($template->whatsapp_template_id && ($account = WhatsAppAccount::query()->where('status', 'connected')->first())) {
            rescue(fn () => $delete->handle($account, $template), report: false);
        }
        $template->delete();

        return redirect()->route('app.templates.index')->with('success', 'Template deleted');
    }

    public function submit(MessageTemplate $template, SubmitTemplateService $submit)
    {
        try {
            $submit->handle($template);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Submission failed: '.$e->getMessage());
        }

        return back()->with('success', 'Template submitted for review. Meta usually reviews templates within minutes.');
    }

    public function sync(SyncTemplatesService $sync)
    {
        $accounts = WhatsAppAccount::query()->where('status', 'connected')->get();

        if ($accounts->isEmpty()) {
            return back()->with('warning', 'Connect WhatsApp first.');
        }

        $count = 0;
        try {
            foreach ($accounts as $account) {
                $count += count($sync->handle($account));
            }
        } catch (RuntimeException $e) {
            return back()->with('error', 'Sync failed: '.$e->getMessage());
        }

        return back()->with('success', "{$count} template(s) synced from Meta");
    }

    // ------------------------------------------------------------------

    protected function editable(MessageTemplate $t): bool
    {
        return in_array($t->status, ['draft', 'rejected'], true);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:512'],
            'category' => ['required', Rule::in(['marketing', 'utility', 'authentication'])],
            'language' => ['required', Rule::in(array_keys(self::LANGUAGES))],
            'header' => ['nullable', 'string', 'max:60'],
            'body' => ['required_unless:category,authentication', 'nullable', 'string', 'max:1024'],
            'footer' => ['nullable', 'string', 'max:60'],
            'variables' => ['nullable', 'array', 'max:20'],
            'variables.*.key' => ['required', 'string', 'max:10'],
            'variables.*.value' => ['required', 'string', 'max:200'],
            'buttons' => ['nullable', 'array', 'max:10'],
            'buttons.*.type' => ['required', Rule::in(['QUICK_REPLY', 'URL', 'PHONE_NUMBER'])],
            'buttons.*.text' => ['required', 'string', 'max:25'],
            'buttons.*.url' => ['nullable', 'required_if:buttons.*.type,URL', 'url', 'max:2000'],
            'buttons.*.phone_number' => ['nullable', 'required_if:buttons.*.type,PHONE_NUMBER', 'string', 'max:20'],
        ]);

        $data['name'] = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($data['name'])), '_');
        $data['header'] = filled($data['header'] ?? null) ? ['type' => 'text', 'text' => $data['header']] : null;

        if ($data['category'] === 'authentication') {
            $data['body'] = '{{1}} is your verification code.';
            $data['header'] = null;
            $data['footer'] = null;
            $data['buttons'] = [];
            $data['variables'] = [];
        }

        $data['variables'] = array_values($data['variables'] ?? []);
        $data['buttons'] = array_values(array_map(fn ($b) => array_filter($b, fn ($v) => $v !== null && $v !== ''), $data['buttons'] ?? []));

        return $data;
    }

    public static function languageOptions(): array
    {
        return collect(self::LANGUAGES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values()->all();
    }

    public static function row(MessageTemplate $t, bool $full = false): array
    {
        return [
            'id' => $t->id,
            'name' => $t->name,
            'category' => $t->category,
            'language' => $t->language,
            'status' => $t->status,
            'body' => $t->body,
            'rejection_reason' => $t->rejection_reason,
            'synced_at' => $t->synced_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'editable' => in_array($t->status, ['draft', 'rejected'], true),
        ] + ($full ? [
            'header' => $t->header['text'] ?? null,
            'footer' => $t->footer,
            'buttons' => $t->buttons ?? [],
            'variables' => $t->variables ?? [],
            'whatsapp_template_id' => $t->whatsapp_template_id,
        ] : []);
    }
}
