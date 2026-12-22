<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\ContactList;
use App\Services\Contacts\ContactImportService;
use App\Services\Contacts\GoogleContactsService;
use App\Support\Countries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * "Import from Google": the user signs in to Google with read-only access to
 * their contacts, we fetch them once (the token is not stored), show a preview,
 * and import the ones they confirm. Google redirect URI to register:
 *   {APP_URL}/admin/contacts/google/callback
 */
class GoogleContactsController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(Request $request)
    {
        abort_unless(static::enabled(), 404);
        $request->session()->put('google_contacts_list', $request->integer('list') ?: null);

        return Socialite::driver('google')
            ->redirectUrl(route('app.contacts.google.callback'))
            ->scopes([GoogleContactsService::SCOPE])
            ->with(['prompt' => 'consent select_account', 'include_granted_scopes' => 'true'])
            ->redirect();
    }

    public function callback(Request $request, GoogleContactsService $google)
    {
        abort_unless(static::enabled(), 404);
        $back = ($list = $request->session()->pull('google_contacts_list')) ? "/admin/contact-lists/{$list}" : '/admin/contacts';

        if ($request->filled('error')) {
            return redirect($back)->with('warning', 'Google import cancelled.');
        }

        try {
            $user = Socialite::driver('google')->redirectUrl(route('app.contacts.google.callback'))->user();
            $rows = $google->fetch($user->token);
        } catch (Throwable $e) {
            Log::warning('Google contacts import failed', ['error' => $e->getMessage()]);

            return redirect($back)->with('error', 'Could not read your Google contacts: '.$e->getMessage());
        }

        if (! $rows) {
            return redirect($back)->with('warning', 'No contacts with phone numbers were found in that Google account.');
        }

        Cache::put($this->key($request), ['rows' => $rows, 'account' => $user->getEmail(), 'list' => $list], now()->addMinutes(30));

        return redirect($back.'?google=review');
    }

    public function import(Request $request, ContactImportService $importer)
    {
        $data = $request->validate(['country' => ['nullable', 'string', 'size:2'], 'list_id' => ['nullable', 'integer']]);
        $cached = Cache::pull($this->key($request));

        if (! $cached) {
            return back()->with('warning', 'The Google contacts expired. Click "Import from Google" again.');
        }

        $company = $request->attributes->get('company');
        $list = isset($data['list_id']) ? ContactList::query()->find($data['list_id']) : null;
        $result = $importer->importRows($company, $cached['rows'], $list, Countries::codeFor($data['country'] ?? null) ?? $company->dialCode());
        $message = "Imported {$result['created']} new and updated {$result['updated']} contact(s) from Google";

        return redirect($cached['list'] ? "/admin/contact-lists/{$cached['list']}" : '/admin/contacts')
            ->with($result['skipped'] ? 'warning' : 'success', $result['skipped'] ? $message.". {$result['skipped']} skipped. ".implode(' ', array_slice($result['errors'], 0, 3)) : $message);
    }

    public function discard(Request $request)
    {
        $cached = Cache::pull($this->key($request));

        return redirect(($cached['list'] ?? null) ? "/admin/contact-lists/{$cached['list']}" : '/admin/contacts');
    }

    /** Preview for the page that shows the review dialog (?google=review). */
    public static function review(Request $request): ?array
    {
        if ($request->query('google') !== 'review' || ! ($cached = Cache::get((new static)->key($request)))) {
            return null;
        }

        return ['count' => count($cached['rows']), 'account' => $cached['account'], 'sample' => array_slice($cached['rows'], 0, 8)];
    }

    protected function key(Request $request): string
    {
        return 'google-contacts:'.$request->user()->id.':'.$request->attributes->get('company')?->id;
    }
}
