<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\Contact;
use App\Models\Conversation;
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
