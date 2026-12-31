<?php

namespace App\Services\WhatsApp\Templates;

use App\Models\MessageTemplate;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppAccount;
use RuntimeException;

/**
 * Turn a locally drafted template into Meta components and submit it
 * for review under the company's WhatsApp Business Account.
 */
class SubmitTemplateService
{
    public function __construct(
        protected CreateTemplateService $createTemplate,
        protected UploadTemplateSampleService $uploadSample,
    ) {}

    public function handle(MessageTemplate $template, ?WhatsAppAccount $account = null): MessageTemplate
    {
        $account ??= WhatsAppAccount::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $template->company_id)
            ->where('status', 'connected')
            ->first();

        if (! $account) {
            throw new RuntimeException('Connect a WhatsApp Business Account before submitting templates.');
        }

        $name = $this->normalizeName($template->name);

        // A document, image or video header needs a sample file uploaded to
        // Meta first; its handle goes in the header's example.
        $headerHandle = null;
        $format = $this->mediaHeaderFormat($template);
        if ($format) {
            [$content, $mime, $filename] = $this->uploadSample->sampleFor($format, $template->header['url'] ?? null);
            $headerHandle = $this->uploadSample->handle($account, $content, $mime, $filename);
        }
        $components = $this->buildComponents($template, $headerHandle);

        $response = $this->createTemplate->handle(
            $account,
            $name,
            $template->language ?: 'en',
            strtoupper($template->category),
            $components
        );

        $template->fill([
            'name' => $name,
            'category' => strtolower($response['category'] ?? $template->category),
            'components' => $components,
            'rejection_reason' => null,
            'synced_at' => now(),
        ]);
        $template->recordAccount(
            $account->id,
            isset($response['id']) ? (string) $response['id'] : $template->whatsapp_template_id,
            $this->mapStatus($response['status'] ?? 'PENDING'),
        );
        $template->save();

        return $template;
    }

    /**
     * Meta template names: lowercase letters, digits and underscores.
     */
    public function normalizeName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9]+/', '_', $name) ?? '';

        return trim($name, '_') ?: 'template_'.time();
    }

    /** DOCUMENT, IMAGE or VIDEO when the draft has such a header (header.type). */
    public function mediaHeaderFormat(MessageTemplate $template): ?string
    {
        if ($template->isAuthentication() || ! is_array($template->header)) {
            return null;
        }
        $type = strtoupper((string) ($template->header['type'] ?? ''));

        return in_array($type, ['DOCUMENT', 'IMAGE', 'VIDEO'], true) ? $type : null;
    }

    /**
     * @param  string|null  $headerHandle  Meta's handle for the uploaded sample of a media header.
     * @return array<int, array<string, mixed>>
     */
    public function buildComponents(MessageTemplate $template, ?string $headerHandle = null): array
    {
        // Authentication templates use Meta's preset copy-code layout.
        if ($template->isAuthentication()) {
            return [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'FOOTER', 'code_expiration_minutes' => 10],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => 'Copy code']]],
            ];
        }

        $examples = collect($template->variables ?? [])
            ->map(fn ($v) => is_array($v) ? ($v['value'] ?? reset($v)) : $v)
            ->values()
            ->all();

        $components = [];

        $header = $template->header;
        if (is_array($header) && ! empty($header['text']) && strtolower($header['type'] ?? 'text') === 'text') {
            $headerComponent = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => $header['text']];

            if (MessageTemplate::countPlaceholders($header['text']) > 0) {
                $headerComponent['example'] = ['header_text' => [$examples[0] ?? 'Sample']];
            }

            $components[] = $headerComponent;
        } elseif (($format = $this->mediaHeaderFormat($template)) && $headerHandle) {
            $components[] = ['type' => 'HEADER', 'format' => $format, 'example' => ['header_handle' => [$headerHandle]]];
        }

        $body = (string) $template->body;
        $bodyComponent = ['type' => 'BODY', 'text' => $body];
        $count = MessageTemplate::countPlaceholders($body);

        if ($count > 0) {
            $values = [];
            for ($i = 0; $i < $count; $i++) {
                $values[] = (string) ($examples[$i] ?? 'Sample '.($i + 1));
            }
            $bodyComponent['example'] = ['body_text' => [$values]];
        }

        $components[] = $bodyComponent;

        if (filled($template->footer)) {
            $components[] = ['type' => 'FOOTER', 'text' => (string) $template->footer];
        }

        $buttons = collect($template->buttons ?? [])
            ->map(function ($button, $key) {
                // Support both [{type,text,url}] and key/value {"QUICK_REPLY": "Yes"} shapes.
                if (! is_array($button)) {
                    $button = ['type' => is_string($key) ? $key : 'QUICK_REPLY', 'text' => $button];
                }

                $type = strtoupper($button['type'] ?? 'QUICK_REPLY');
                $out = ['type' => $type, 'text' => (string) ($button['text'] ?? 'Reply')];

                if ($type === 'URL') {
                    $out['url'] = $button['url'] ?? '';

                    // Meta refuses a dynamic link ({{1}} at the end) without a sample of the full link.
                    if (str_contains($out['url'], '{{1}}')) {
                        $sample = $button['example'] ?? null;
                        $sample = is_array($sample) ? ($sample[0] ?? null) : $sample;
                        $out['example'] = [(string) ($sample ?: str_replace('{{1}}', 'sample', $out['url']))];
                    }
                }
                if ($type === 'PHONE_NUMBER') {
                    $out['phone_number'] = $button['phone_number'] ?? '';
                }

                return $out;
            })
            ->values()
            ->all();

        if ($buttons) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
        }

        return $components;
    }

    protected function mapStatus(string $status): string
    {
        return match (strtoupper($status)) {
            'APPROVED' => 'approved',
            'REJECTED' => 'rejected',
            default => 'pending',
        };
    }
}
