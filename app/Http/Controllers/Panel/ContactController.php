<?php

namespace App\Http\Controllers\Panel;

use App\Exceptions\SubscriptionRequiredException;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactList;
use App\Services\Billing\BillingService;
use App\Services\Contacts\ContactImportService;
use App\Support\Countries;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;

class ContactController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only('search', 'status', 'list');

        $contacts = Contact::query()
            ->with('contactLists:id,name')
            ->when($filters['search'] ?? null, function ($q, $s) {
                $digits = preg_replace('/\D/', '', $s);
                $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('whatsapp_name', 'like', "%{$s}%")
                    ->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%")));
            })
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['list'] ?? null, fn ($q, $l) => $q->whereHas('contactLists', fn ($w) => $w->whereKey($l)))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Contact $c) => static::row($c));

        return Inertia::render('Contacts/Index', [
            'contacts' => $contacts,
            'filters' => $filters,
            'lists' => ContactList::query()->orderBy('name')->get(['id', 'name']),
            'google' => ['enabled' => GoogleContactsController::enabled(), 'review' => GoogleContactsController::review(request())],
            'countries' => static::countries(),
            'total' => Contact::query()->count(),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Contacts/Form', [
            'contact' => null,
            'lists' => ContactList::query()->orderBy('name')->get(['id', 'name']),
            'countries' => static::countries(),
            'defaultCountry' => $request->attributes->get('company')?->countryIso2(),
        ]);
    }

    public function store(Request $request, BillingService $billing)
    {
        $company = $request->attributes->get('company');

        try {
            $billing->ensureCanAddContacts($company);
        } catch (SubscriptionRequiredException $e) {
            return back()->with('error', $e->getMessage());
        }

        $data = $this->validated($request);
        $contact = Contact::create(collect($data)->except('lists')->all());
        $this->syncLists($contact, $data['lists'] ?? []);

        return redirect()->route('app.contacts.index')->with('success', 'Contact added');
    }

    public function edit(Request $request, Contact $contact)
    {
        return Inertia::render('Contacts/Form', [
            'contact' => static::row($contact->load('contactLists:id,name')) + ['country_iso' => Countries::detect($contact->phone)['iso2'] ?? null],
            'lists' => ContactList::query()->orderBy('name')->get(['id', 'name']),
            'countries' => static::countries(),
            'defaultCountry' => $request->attributes->get('company')?->countryIso2(),
        ]);
    }

    public function update(Request $request, Contact $contact)
    {
        $data = $this->validated($request, $contact);
        $contact->update(collect($data)->except('lists')->all());
        $this->syncLists($contact, $data['lists'] ?? []);

        return redirect()->route('app.contacts.index')->with('success', 'Contact saved');
    }

    public function destroy(Contact $contact)
    {
        $lists = $contact->contactLists()->get();
        $contact->delete();
        $lists->each(fn ($l) => $l->update(['contacts_count' => $l->contacts()->count()]));

        return redirect()->route('app.contacts.index')->with('success', 'Contact deleted');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['add_to_list', 'delete'])],
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['integer'],
            'list_id' => ['required_if:action,add_to_list', 'nullable', 'integer'],
        ]);

        $ids = Contact::query()->whereKey($data['ids'])->pluck('id');

        if ($data['action'] === 'delete') {
            Contact::query()->whereKey($ids)->get()->each->delete();
            ContactList::query()->get()->each(fn ($l) => $l->update(['contacts_count' => $l->contacts()->count()]));

            return back()->with('success', $ids->count().' contact(s) deleted');
        }

        $list = ContactList::query()->findOrFail($data['list_id']);
        $list->contacts()->syncWithoutDetaching($ids);
        $list->update(['contacts_count' => $list->contacts()->count()]);

        return back()->with('success', $ids->count().' contact(s) added to '.$list->name);
    }

    public function import(Request $request, ContactImportService $importer)
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', ContactImportService::EXTENSIONS)],
            'country' => ['nullable', 'string', 'size:2'],
            'list_id' => ['nullable', 'integer'],
        ], ['file.extensions' => 'Upload an Excel (.xlsx) or CSV file. Old .xls files: open in Excel and "Save as" Excel Workbook (.xlsx).'], ['file' => 'file']);

        $company = $request->attributes->get('company');
        $list = isset($data['list_id']) ? ContactList::query()->find($data['list_id']) : null;

        try {
            $result = $importer->importUpload($company, $data['file'], $list, Countries::codeFor($data['country'] ?? null) ?? $company->dialCode());
        } catch (RuntimeException $e) {
            return back()->with('error', 'Import failed: '.$e->getMessage());
        }

        $message = "Imported {$result['created']} new and updated {$result['updated']} contact(s)";

        return $result['skipped']
            ? back()->with('warning', $message.". {$result['skipped']} row(s) skipped. ".implode(' ', array_slice($result['errors'], 0, 5)))
            : back()->with('success', $message);
    }

    // ------------------------------------------------------------------

    protected function validated(Request $request, ?Contact $contact = null): array
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'size:2'],
            'phone' => ['required', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(['active', 'blocked', 'archived'])],
            'lists' => ['nullable', 'array'],
            'lists.*' => ['integer'],
        ], [], ['phone' => 'WhatsApp number']);

        $company = $request->attributes->get('company');
        $number = Phone::withCountry($data['phone'], Countries::codeFor($data['country'] ?? null) ?? $company?->dialCode());

        if (! Phone::isValid($number)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid WhatsApp number (pick the country, or type it with + and the country code).']);
        }

        if (Contact::query()->where('phone', $number)->when($contact, fn ($q) => $q->whereKeyNot($contact->id))->exists()) {
            throw ValidationException::withMessages(['phone' => 'A contact with this number already exists.']);
        }

        unset($data['country']);
        $data['phone'] = $number;

        return $data;
    }

    protected function syncLists(Contact $contact, array $ids): void
    {
        $before = $contact->contactLists()->pluck('contact_lists.id');
        $contact->contactLists()->sync(ContactList::query()->whereKey($ids)->pluck('id'));
        ContactList::query()->whereKey($before->merge($ids)->unique())->get()
            ->each(fn ($l) => $l->update(['contacts_count' => $l->contacts()->count()]));
    }

    public static function row(Contact $c): array
    {
        $country = Countries::detect($c->phone);

        return [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => '+'.$c->phone,
            'email' => $c->email,
            'whatsapp_name' => $c->whatsapp_name,
            'status' => $c->status,
            'country' => $country ? trim($country['emoji'].' '.$country['name']) : null,
            'lists' => $c->relationLoaded('contactLists') ? $c->contactLists->map->only('id', 'name')->values() : [],
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }

    public static function countries(): array
    {
        return collect(Countries::options())->map(fn ($label, $iso) => ['value' => $iso, 'label' => $label])->values()->all();
    }
}
