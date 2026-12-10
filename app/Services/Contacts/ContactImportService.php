<?php

namespace App\Services\Contacts;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Scopes\CompanyScope;
use App\Services\Billing\BillingService;
use App\Support\Phone;
use RuntimeException;

/**
 * Import contacts from a CSV file (phone, name, email, ...).
 *
 * The header row is detected automatically; a file without a header is
 * read as: phone, name, email. Existing contacts (same phone) are updated.
 */
class ContactImportService
{
    protected const PHONE_HEADERS = ['phone', 'phone number', 'phone_number', 'mobile', 'msisdn', 'number', 'whatsapp', 'whatsapp number', 'tel', 'telephone'];

    protected const NAME_HEADERS = ['name', 'full name', 'full_name', 'contact', 'customer', 'first name', 'first_name'];

    protected const EMAIL_HEADERS = ['email', 'e-mail', 'email address'];

    /**
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function import(
        Company $company,
        string $path,
        ?ContactList $list = null,
        ?string $defaultCountryCode = null,
    ): array {
        $handle = @fopen($path, 'r');

        if (! $handle) {
            throw new RuntimeException('Could not read the uploaded file.');
        }

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $columns = null;
        $line = 0;
        $contactIds = [];
        $limit = app(BillingService::class)->usage($company)['contacts'];
        $room = $limit['limit'] === null ? PHP_INT_MAX : max(0, $limit['limit'] - $limit['used']);
        $overLimit = 0;

        try {
            while (($row = fgetcsv($handle, 0, $this->delimiter($path))) !== false) {
                $line++;
                $row = array_map(fn ($v) => trim((string) $v, " \t\n\r\0\x0B\xEF\xBB\xBF"), $row);

                if ($row === [''] || $row === []) {
                    continue;
                }

                if ($columns === null) {
                    $columns = $this->detectColumns($row);

                    if ($columns['header']) {
                        continue;
                    }
                }

                $phone = Phone::normalize($row[$columns['phone']] ?? '', $defaultCountryCode);

                if (! Phone::isValid($phone)) {
                    $result['skipped']++;
                    if (count($result['errors']) < 20) {
                        $result['errors'][] = "Line {$line}: invalid phone number \"".($row[$columns['phone']] ?? '').'"';
                    }

                    continue;
                }

                $attributes = array_filter([
                    'name' => $columns['name'] !== null ? ($row[$columns['name']] ?? null) : null,
                    'email' => $columns['email'] !== null && filter_var($row[$columns['email']] ?? '', FILTER_VALIDATE_EMAIL)
                        ? $row[$columns['email']]
                        : null,
                ]);

                $contact = Contact::withoutGlobalScope(CompanyScope::class)
                    ->withTrashed()
                    ->firstOrNew(['company_id' => $company->id, 'phone' => $phone]);

                $isNew = ! $contact->exists || $contact->trashed();

                if ($isNew && $room <= 0) {
                    $result['skipped']++;
                    $overLimit++;

                    continue;
                }

                $isNew && $room--;

                $contact->fill($attributes);
                $contact->status ??= 'active';
                $contact->deleted_at = null;
                $contact->save();

                $isNew ? $result['created']++ : $result['updated']++;
                $contactIds[] = $contact->id;
            }
        } finally {
            fclose($handle);
        }

        if ($overLimit) {
            array_unshift($result['errors'], "{$overLimit} new contact(s) not added: your plan allows ".number_format($limit['limit']).' contacts. Upgrade under Billing to add more.');
        }

        if ($list && $contactIds) {
            foreach (array_chunk(array_unique($contactIds), 500) as $chunk) {
                $list->contacts()->syncWithoutDetaching($chunk);
            }

            $list->update(['contacts_count' => $list->contacts()->count()]);
        }

        return $result;
    }

    /**
     * @return array{header: bool, phone: int, name: int|null, email: int|null}
     */
    protected function detectColumns(array $row): array
    {
        $lower = array_map(fn ($v) => strtolower($v), $row);
        $find = fn (array $names) => collect($lower)->search(fn ($v) => in_array($v, $names, true));

        $phone = $find(self::PHONE_HEADERS);

        if ($phone !== false) {
            $name = $find(self::NAME_HEADERS);
            $email = $find(self::EMAIL_HEADERS);

            return [
                'header' => true,
                'phone' => $phone,
                'name' => $name === false ? null : $name,
                'email' => $email === false ? null : $email,
            ];
        }

        // No header: phone, name, email.
        return ['header' => false, 'phone' => 0, 'name' => 1, 'email' => 2];
    }

    protected function delimiter(string $path): string
    {
        $first = (string) @file_get_contents($path, false, null, 0, 2048);

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }
}
