<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\Contact;
use App\Models\Conversation;
use App\Services\Billing\BillingService;
use App\Support\ApiResponse;
use App\Support\Countries;
use App\Support\Phone;
use Illuminate\Http\Request;

class ContactController extends MobileController
{
    /**
     * GET /contacts?search=&page=
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $digits = preg_replace('/\D+/', '', $search);

        $page = Contact::query()
            ->when($search !== '', function ($q) use ($search, $digits) {
                $q->where(function ($q) use ($search, $digits) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('whatsapp_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");

                    if ($digits !== '') {
                        $q->orWhere('phone', 'like', "%{$digits}%");
                    }
                });
            })
            ->orderByRaw("COALESCE(NULLIF(name, ''), NULLIF(whatsapp_name, ''), phone)")
            ->paginate(50, ['*'], 'page', $this->page($request));

        return $this->paginated($page, fn ($c) => static::contact($c));
    }

    public function show(Contact $contact)
    {
        $conversations = Conversation::query()
            ->where('contact_id', $contact->id)
            ->with('whatsappPhoneNumber', 'contact')
            ->latest('last_message_at')
            ->get();

        return ApiResponse::data(array_merge(static::contact($contact), [
            'lists' => $contact->contactLists()->pluck('name')->values(),
            'conversations' => $conversations->map(fn ($c) => static::conversation($c))->values(),
        ]));
    }

    /**
     * Save a contact (updates the existing one with the same number).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:25'],
            'country' => ['nullable', 'string', 'size:2'],
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $company = $this->company($request);
        $code = Countries::codeFor($data['country'] ?? '') ?? $company->dialCode();
        $phone = Phone::withCountry($data['phone'], $code);

        if (strlen($phone) < 8) {
            return ApiResponse::error('Enter a valid WhatsApp number.', 422, ['phone' => ['Enter a valid WhatsApp number.']]);
        }

        $contact = Contact::query()->withTrashed()->firstOrNew(['phone' => $phone]);
        $contact->fill(array_filter([
            'company_id' => $company->id,
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
        ], fn ($v) => $v !== null));
        $contact->status ??= 'active';
        $contact->save();

        if ($contact->trashed()) {
            $contact->restore();
        }

        return ApiResponse::data(static::contact($contact), $contact->wasRecentlyCreated ? 'Contact saved.' : 'Contact updated.', $contact->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * POST /contacts/sync — contacts the user picked from the phone's address
     * book, in batches of up to 500. New numbers are added (within the plan's
     * contact limit); a number already in WatNexus only gets a name if it has
     * none, so names typed in WatNexus are never overwritten.
     */
    public function sync(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'country' => ['nullable', 'string', 'size:2'],
            'contacts' => ['required', 'array', 'min:1', 'max:500'],
            'contacts.*.phone' => ['required', 'string', 'max:40'],
            'contacts.*.name' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->company($request);
        $code = Countries::codeFor($data['country'] ?? '') ?? $company->dialCode();
        $usage = $billing->usage($company)['contacts'];
        $room = $usage['limit'] === null ? PHP_INT_MAX : max(0, $usage['limit'] - $usage['used']);
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'invalid' => 0, 'over_limit' => 0];
        $seen = [];

        foreach ($data['contacts'] as $item) {
            $phone = Phone::withCountry($item['phone'], $code);
            $name = trim((string) ($item['name'] ?? ''));

            if (strlen($phone) < 8 || strlen($phone) > 15) {
                $result['invalid']++;

                continue;
            }

            // The same person often has one number saved twice.
            if (isset($seen[$phone])) {
                continue;
            }
            $seen[$phone] = true;

            $contact = Contact::query()->withTrashed()->where('phone', $phone)->first();

            if (! $contact || $contact->trashed()) {
                if ($room <= 0) {
                    $result['over_limit']++;

                    continue;
                }
                $room--;
            }

            $isNew = ! $contact;
            $contact ??= new Contact(['company_id' => $company->id, 'phone' => $phone, 'status' => 'active']);
            $changed = $isNew || $contact->trashed();

            if ($name !== '' && blank($contact->name)) {
                $contact->name = $name;
                $changed = true;
            }

            if (! $changed) {
                $result['unchanged']++;

                continue;
            }

            $contact->metadata = array_merge($contact->metadata ?? [], ['source' => $contact->metadata['source'] ?? 'phone_contacts']);
            $contact->deleted_at = null;
            $contact->save();
            $result[$isNew ? 'created' : 'updated']++;
        }

        $message = $result['over_limit']
            ? sprintf('Added %d contacts. %d were not added because your plan\'s contact limit is reached; upgrade under Billing to add more.', $result['created'], $result['over_limit'])
            : sprintf('Added %d new and updated %d contacts.', $result['created'], $result['updated']);

        return ApiResponse::data($result, $message);
    }

    public function update(Request $request, Contact $contact)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'blocked' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('name', $data)) {
            $contact->name = $data['name'];
        }

        if (array_key_exists('email', $data)) {
            $contact->email = $data['email'];
        }

        if (array_key_exists('blocked', $data) && $data['blocked'] !== null) {
            $contact->status = $data['blocked'] ? 'blocked' : 'active';
        }

        $contact->save();

        return ApiResponse::data(static::contact($contact), 'Contact updated.');
    }
}
