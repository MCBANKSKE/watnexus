<?php

namespace App\Services\Contacts;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Scopes\CompanyScope;
use App\Services\Billing\BillingService;
use App\Support\Phone;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

/**
 * Import contacts from a CSV or Excel file (phone, name, email, ...).
 *
 * The header row is detected automatically; a file without a header is
 * read as: phone, name, email. Existing contacts (same phone) are updated.
 */
class ContactImportService
{
    protected const PHONE_HEADERS = ['phone', 'phone number', 'phone_number', 'mobile', 'msisdn', 'number', 'whatsapp', 'whatsapp number', 'tel', 'telephone', 'phone 1 - value', 'mobile phone', 'primary phone'];

    protected const NAME_HEADERS = ['name', 'full name', 'full_name', 'contact', 'customer', 'first name', 'first_name', 'given name', 'display name'];

    protected const EMAIL_HEADERS = ['email', 'e-mail', 'email address', 'e-mail 1 - value', 'e-mail address'];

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

                // Google Contacts exports put several numbers in one cell: "+254 7.. ::: +254 7..".
                $rawPhone = trim(explode(':::', $row[$columns['phone']] ?? '')[0]);
                $phone = Phone::normalize($rawPhone, $defaultCountryCode);

                if (! Phone::isValid($phone)) {
                    $result['skipped']++;
                    if (count($result['errors']) < 20) {
                        $result['errors'][] = "Line {$line}: invalid phone number \"".($row[$columns['phone']] ?? '').'"';
                    }

                    continue;
                }

                $attributes = array_filter([
                    'name' => trim(($columns['name'] !== null ? ($row[$columns['name']] ?? '') : '').' '.($columns['last_name'] !== null ? ($row[$columns['last_name']] ?? '') : '')) ?: null,
                    'email' => $columns['email'] !== null && filter_var($email = trim(explode(':::', $row[$columns['email']] ?? '')[0]), FILTER_VALIDATE_EMAIL)
                        ? $email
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

    /** File types people can upload: CSV, Excel (.xlsx) and OpenDocument (.ods). */
    public const EXTENSIONS = ['csv', 'txt', 'xlsx', 'ods'];

    /**
     * Import an uploaded CSV or Excel file.
     *
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function importUpload(Company $company, UploadedFile $file, ?ContactList $list = null, ?string $defaultCountryCode = null): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['xlsx', 'ods'], true)) {
            return $this->import($company, $file->getRealPath(), $list, $defaultCountryCode);
        }

        $csv = $this->spreadsheetToCsv($file->getRealPath(), $extension);

        try {
            return $this->import($company, $csv, $list, $defaultCountryCode);
        } finally {
            @unlink($csv);
        }
    }

    /** Copy the first sheet of an .xlsx / .ods file into a temporary CSV file. */
    public function spreadsheetToCsv(string $path, string $extension): string
    {
        $reader = $extension === 'ods' ? new OdsReader : new XlsxReader;

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new RuntimeException('Could not read the Excel file. Save it as "Excel Workbook (.xlsx)" or CSV and try again.');
        }

        $csv = tempnam(sys_get_temp_dir(), 'contacts');
        $out = fopen($csv, 'w');

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    fputcsv($out, array_map(fn ($value) => $this->cellText($value), $row->toArray()));
                }

                break; // Only the first sheet.
            }
        } finally {
            $reader->close();
            fclose($out);
        }

        return $csv;
    }

    /** Excel stores phone numbers as numbers (254712345678.0, 7.12E+8): write them out in full. */
    protected function cellText(mixed $value): string
    {
        return match (true) {
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            default => trim((string) $value),
        };
    }

    /**
     * Import rows that are already parsed (e.g. from Google Contacts).
     *
     * @param  iterable<array{phone: string, name: ?string, email: ?string}>  $rows
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function importRows(Company $company, iterable $rows, ?ContactList $list = null, ?string $defaultCountryCode = null): array
    {
        $path = tempnam(sys_get_temp_dir(), 'contacts');
        $handle = fopen($path, 'w');
        fputcsv($handle, ['phone', 'name', 'email']);
        foreach ($rows as $row) {
            fputcsv($handle, [$row['phone'] ?? '', $row['name'] ?? '', $row['email'] ?? '']);
        }
        fclose($handle);

        try {
            return $this->import($company, $path, $list, $defaultCountryCode);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array{header: bool, phone: int, name: int|null, email: int|null, last_name: int|null}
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
                // Only join a surname onto a first-name column, never onto a full "name".
                'last_name' => $name !== false && in_array($lower[$name], ['first name', 'first_name', 'given name'], true)
                    && ($last = $find(['last name', 'last_name', 'surname', 'family name'])) !== false ? $last : null,
            ];
        }

        // No header: phone, name, email.
        return ['header' => false, 'phone' => 0, 'name' => 1, 'email' => 2, 'last_name' => null];
    }

    protected function delimiter(string $path): string
    {
        $first = (string) @file_get_contents($path, false, null, 0, 2048);

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }
}
