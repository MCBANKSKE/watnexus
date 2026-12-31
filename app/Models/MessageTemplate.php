<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'whatsapp_template_id',
        'name',
        'category',
        'language',
        'status',
        'body',
        'header',
        'footer',
        'buttons',
        'components',
        'variables',
        'rejection_reason',
        'synced_at',
        'metadata',
    ];

    protected $casts = [
        'header' => 'array',
        'buttons' => 'array',
        'components' => 'array',
        'variables' => 'array',
        'metadata' => 'array',
        'synced_at' => 'datetime',
    ];

    /**
     * Company that owns the template.
     */
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Messages sent using this template.
     */
    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Campaigns using this template.
     */
    public function campaigns()
    {
        return $this->hasMany(Campaign::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isAuthentication(): bool
    {
        return $this->category === 'authentication';
    }

    /**
     * Body text, falling back to the BODY component synced from Meta.
     */
    public function bodyText(): string
    {
        if (filled($this->body)) {
            return (string) $this->body;
        }

        return (string) ($this->component('BODY')['text'] ?? '');
    }

    /**
     * Where this template lives at Meta. Templates belong to a WhatsApp
     * Business Account (WABA), so a company with numbers on two WABAs can have
     * the same template approved on one and missing on the other.
     *
     * @return array<int, array{template_id: ?string, status: string}> keyed by our whatsapp_accounts.id
     */
    public function accountStatuses(): array
    {
        $accounts = [];
        foreach (($this->metadata['accounts'] ?? []) as $id => $entry) {
            $accounts[(int) $id] = ['template_id' => $entry['template_id'] ?? null, 'status' => (string) ($entry['status'] ?? 'pending')];
        }

        // Older rows only know the account they were last synced from.
        if (! $accounts && ! empty($this->metadata['whatsapp_account_id'])) {
            $accounts[(int) $this->metadata['whatsapp_account_id']] = ['template_id' => $this->whatsapp_template_id, 'status' => (string) $this->status];
        }

        return $accounts;
    }

    /**
     * Record the template's state on one business account (not saved). The
     * row's own status reads approved while any account has it approved, so
     * sending from an account where it is approved keeps working while it is
     * under review on another.
     */
    public function recordAccount(int $accountId, ?string $templateId, string $status, bool $latest = true): static
    {
        $accounts = $this->accountStatuses();
        $accounts[$accountId] = ['template_id' => $templateId, 'status' => $status];

        $metadata = $this->metadata ?? [];
        $metadata['accounts'] = $accounts;
        if ($latest) {
            $metadata['whatsapp_account_id'] = $accountId;
        }
        $this->metadata = $metadata;

        if ($templateId && ($latest || ! $this->whatsapp_template_id)) {
            $this->whatsapp_template_id = $templateId;
        }
        $this->status = collect($accounts)->contains(fn ($a) => $a['status'] === 'approved') ? 'approved' : $status;

        return $this;
    }

    /**
     * The template's status for one business account: "missing" when Meta
     * knows it only on other accounts. A template never sent to Meta (no
     * account recorded) keeps its own status.
     */
    public function statusForAccount(?int $accountId): string
    {
        $accounts = $this->accountStatuses();

        if (! $accounts) {
            return (string) $this->status;
        }

        return $accounts[(int) $accountId]['status'] ?? 'missing';
    }

    /** The template's status for messages sent from this number. */
    public function statusFor(WhatsAppPhoneNumber $number): string
    {
        return $this->statusForAccount($number->whatsapp_account_id);
    }

    /**
     * Number of {{n}} placeholders in a piece of template text.
     */
    public static function countPlaceholders(?string $text): int
    {
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', (string) $text, $matches);

        return empty($matches[1]) ? 0 : max(array_map('intval', $matches[1]));
    }

    public function bodyPlaceholderCount(): int
    {
        return static::countPlaceholders($this->bodyText());
    }

    /**
     * Find a Meta component by type (HEADER, BODY, FOOTER, BUTTONS).
     *
     * @return array<string, mixed>|null
     */
    public function component(string $type): ?array
    {
        foreach ($this->components ?? [] as $component) {
            if (strtoupper($component['type'] ?? '') === strtoupper($type)) {
                return $component;
            }
        }

        return null;
    }

    /**
     * Header format: TEXT, IMAGE, VIDEO, DOCUMENT, LOCATION or null.
     */
    public function headerFormat(): ?string
    {
        $header = $this->component('HEADER');

        if ($header) {
            return strtoupper($header['format'] ?? 'TEXT');
        }

        if (is_array($this->header) && ! empty($this->header['type'])) {
            return strtoupper($this->header['type']);
        }

        return null;
    }

    public function headerPlaceholderCount(): int
    {
        if ($this->headerFormat() !== 'TEXT') {
            return 0;
        }

        $text = $this->component('HEADER')['text'] ?? ($this->header['text'] ?? '');

        return static::countPlaceholders($text);
    }

    /**
     * Buttons that require a parameter at send time (dynamic URL / OTP).
     *
     * @return array<int, array{index: int, sub_type: string}>
     */
    public function parameterizedButtons(): array
    {
        $buttons = $this->component('BUTTONS')['buttons'] ?? [];
        $result = [];

        foreach (array_values($buttons) as $index => $button) {
            $type = strtoupper($button['type'] ?? '');

            if ($type === 'OTP' || ($type === 'URL' && str_contains($button['url'] ?? '', '{{'))) {
                $result[] = ['index' => $index, 'sub_type' => 'url'];
            }

            if ($type === 'COPY_CODE') {
                $result[] = ['index' => $index, 'sub_type' => 'copy_code'];
            }
        }

        return $result;
    }

    public function isUsable(): bool
    {
        return in_array($this->status, [
            'approved',
        ]);
    }
}
