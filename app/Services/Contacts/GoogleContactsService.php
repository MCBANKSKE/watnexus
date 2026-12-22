<?php

namespace App\Services\Contacts;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads a user's Google Contacts (People API, read-only) as rows of
 * phone, name, email: one row per phone number.
 */
class GoogleContactsService
{
    public const SCOPE = 'https://www.googleapis.com/auth/contacts.readonly';

    protected const MAX_PAGES = 30; // 30 x 1000 contacts

    /** @return array<int, array{phone: string, name: ?string, email: ?string}> */
    public function fetch(string $accessToken): array
    {
        $rows = [];
        $pageToken = null;
        $pages = 0;

        do {
            $response = Http::withToken($accessToken)->timeout(30)->get('https://people.googleapis.com/v1/people/me/connections', array_filter([
                'personFields' => 'names,emailAddresses,phoneNumbers',
                'pageSize' => 1000,
                'pageToken' => $pageToken,
            ]));

            if ($response->failed()) {
                throw new RuntimeException($response->json('error.message') ?: 'Google did not return your contacts (HTTP '.$response->status().').');
            }

            foreach ($response->json('connections', []) as $person) {
                $name = $person['names'][0]['displayName'] ?? null;
                $email = $person['emailAddresses'][0]['value'] ?? null;
                $seen = [];

                foreach ($person['phoneNumbers'] ?? [] as $phone) {
                    // canonicalForm is E.164 when Google could work out the country.
                    $number = $phone['canonicalForm'] ?? $phone['value'] ?? '';
                    $key = preg_replace('/\D/', '', $number);
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $rows[] = ['phone' => $number, 'name' => $name, 'email' => $email];
                }
            }

            $pageToken = $response->json('nextPageToken');
        } while ($pageToken && ++$pages < self::MAX_PAGES);

        return $rows;
    }
}
