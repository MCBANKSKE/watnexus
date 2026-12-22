<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ContactListController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only('search');

        return Inertia::render('ContactLists/Index', [
            'lists' => ContactList::query()->withCount('contacts')
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
                ->orderBy('name')->paginate(25)->withQueryString()
                ->through(fn (ContactList $l) => static::row($l)),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request)
    {
        $list = ContactList::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('app.contact-lists.show', $list)->with('success', 'List created');
    }

    public function show(Request $request, ContactList $contactList)
    {
        $filters = $request->only('search');

        return Inertia::render('ContactLists/Show', [
            'google' => ['enabled' => GoogleContactsController::enabled(), 'review' => GoogleContactsController::review(request())],
            'list' => static::row($contactList->loadCount('contacts')),
            'contacts' => $contactList->contacts()
                ->when($filters['search'] ?? null, function ($q, $s) {
                    $digits = preg_replace('/\D/', '', $s);
                    $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%")));
                })
                ->orderBy('name')->paginate(25)->withQueryString()
                ->through(fn (Contact $c) => ContactController::row($c)),
            'filters' => $filters,
            'countries' => ContactController::countries(),
        ]);
    }

    public function update(Request $request, ContactList $contactList)
    {
        $contactList->update($this->validated($request));

        return back()->with('success', 'List saved');
    }

    public function destroy(ContactList $contactList)
    {
        $contactList->contacts()->detach();
        $contactList->delete();

        return redirect()->route('app.contact-lists.index')->with('success', 'List deleted');
    }

    /** Contacts to pick from when adding to a list. */
    public function candidates(Request $request, ContactList $contactList)
    {
        $s = (string) $request->query('search', '');
        $digits = preg_replace('/\D/', '', $s);

        return response()->json(Contact::query()
            ->whereDoesntHave('contactLists', fn ($q) => $q->whereKey($contactList->id))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->when($digits !== '', fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%"))))
            ->orderBy('name')->limit(30)->get()
            ->map(fn (Contact $c) => ['id' => $c->id, 'label' => $c->name ? "{$c->name} (+{$c->phone})" : '+'.$c->phone]));
    }

    public function attach(Request $request, ContactList $contactList)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer']]);
        $contactList->contacts()->syncWithoutDetaching(Contact::query()->whereKey($data['ids'])->pluck('id'));
        $contactList->update(['contacts_count' => $contactList->contacts()->count()]);

        return back()->with('success', count($data['ids']).' contact(s) added');
    }

    public function detach(Request $request, ContactList $contactList)
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $contactList->contacts()->detach($data['ids']);
        $contactList->update(['contacts_count' => $contactList->contacts()->count()]);

        return back()->with('success', count($data['ids']).' contact(s) removed from the list');
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);
    }

    public static function row(ContactList $l): array
    {
        return [
            'id' => $l->id,
            'name' => $l->name,
            'description' => $l->description,
            'is_active' => (bool) $l->is_active,
            'contacts_count' => (int) ($l->contacts_count ?? 0),
            'created_at' => $l->created_at?->toIso8601String(),
        ];
    }
}
