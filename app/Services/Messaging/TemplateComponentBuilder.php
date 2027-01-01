<?php

namespace App\Services\Messaging;

use App\Models\Contact;
use App\Models\MessageTemplate;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Build the "components" array Meta expects when SENDING a template,
 * i.e. the parameter values for header / body / button placeholders.
 *
 * (A template's stored `components` are its definition; this class
 * produces the per-message parameters.)
 */
class TemplateComponentBuilder
{
    /**
     * Personalisation tokens that can be used in campaign variables.
     *
     * @var array<string, string>
     */
    public const TOKENS = [
        '{{contact.name}}' => 'Full name',
        '{{contact.first_name}}' => 'First name',
        '{{contact.phone}}' => 'Phone number',
        '{{contact.email}}' => 'Email',
    ];

    /**
     * @param  array<int, string|int|float>  $bodyParams  Values for {{1}}, {{2}}, ... in the body.
     * @param  array<int, string>  $headerParams  Values for a TEXT header placeholder.
     * @param  string|null  $headerMediaUrl  Public link (or media id) for IMAGE/VIDEO/DOCUMENT headers.
     * @param  array<int, string>  $buttonParams  Values for dynamic URL / copy-code buttons, in button order.
     * @return array<int, array<string, mixed>>
     */
    public function build(
        MessageTemplate $template,
        array $bodyParams = [],
        array $headerParams = [],
        ?string $headerMediaUrl = null,
        array $buttonParams = [],
    ): array {
        $components = [];
        $bodyParams = array_values(array_map('strval', $bodyParams));

        $expected = $template->bodyPlaceholderCount();

        if (count($bodyParams) < $expected) {
            throw new InvalidArgumentException(sprintf(
                'Template "%s" needs %d body variable(s) but %d were provided.',
                $template->name,
                $expected,
                count($bodyParams)
            ));
        }

        // Header.
        $format = $template->headerFormat();

        if (in_array($format, ['IMAGE', 'VIDEO', 'DOCUMENT'], true)) {
            // The example's header_handle is only Meta's review sample, never a
            // usable media id, so a send needs a link: the caller's, else the
            // template's own sample link.
            $media = $headerMediaUrl ?: ($template->header['url'] ?? null);

            if (! $media) {
                throw new InvalidArgumentException("Template \"{$template->name}\" has a {$format} header; provide a header media URL.");
            }

            $type = strtolower($format);
            $components[] = [
                'type' => 'header',
                'parameters' => [[
                    'type' => $type,
                    $type => Str::startsWith($media, ['http://', 'https://']) ? ['link' => $media] : ['id' => $media],
                ]],
            ];
        } elseif ($format === 'TEXT' && $template->headerPlaceholderCount() > 0) {
            $components[] = [
                'type' => 'header',
                'parameters' => array_map(
                    fn ($v) => ['type' => 'text', 'text' => $this->safeText($v)],
                    array_slice(array_values($headerParams ?: $bodyParams), 0, $template->headerPlaceholderCount())
                ),
            ];
        }

        // Body.
        if ($expected > 0) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn ($v) => ['type' => 'text', 'text' => $this->safeText($v)],
                    array_slice($bodyParams, 0, $expected)
                ),
            ];
        }

        // Buttons (dynamic URL suffix, OTP/copy code).
        foreach ($template->parameterizedButtons() as $i => $button) {
            $value = $buttonParams[$i] ?? ($template->isAuthentication() ? ($bodyParams[0] ?? null) : null);

            if ($value === null || $value === '') {
                throw new InvalidArgumentException("Template \"{$template->name}\" has a dynamic button; provide a button parameter.");
            }

            $components[] = [
                'type' => 'button',
                'sub_type' => $button['sub_type'],
                'index' => (string) $button['index'],
                'parameters' => [
                    $button['sub_type'] === 'copy_code'
                        ? ['type' => 'coupon_code', 'coupon_code' => (string) $value]
                        : ['type' => 'text', 'text' => (string) $value],
                ],
            ];
        }

        return $components;
    }

    /**
     * Components for an authentication (OTP) template.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forOtp(MessageTemplate $template, string $code): array
    {
        $components = [[
            'type' => 'body',
            'parameters' => [['type' => 'text', 'text' => $code]],
        ]];

        // Authentication templates have a copy-code / one-tap button
        // whose parameter must also be the code.
        $buttons = $template->component('BUTTONS')['buttons'] ?? null;

        if ($template->isAuthentication() && ($buttons === null || ! empty($buttons))) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [['type' => 'text', 'text' => $code]],
            ];
        }

        return $components;
    }

    /**
     * Replace personalisation tokens with the contact's data.
     *
     * @param  array<int, string|null>  $values
     * @return array<int, string>
     */
    public function personalise(array $values, Contact $contact): array
    {
        $name = trim((string) ($contact->name ?: $contact->whatsapp_name));

        $replacements = [
            '{{contact.name}}' => $name !== '' ? $name : 'Customer',
            '{{contact.first_name}}' => $name !== '' ? Str::before($name, ' ') : 'Customer',
            '{{contact.phone}}' => (string) $contact->phone,
            '{{contact.email}}' => (string) ($contact->email ?? ''),
        ];

        return array_map(
            fn ($value) => strtr((string) $value, $replacements),
            array_values($values)
        );
    }

    /**
     * Meta rejects empty parameters and parameters containing new lines,
     * tabs or more than 4 consecutive spaces.
     */
    protected function safeText(string|int|float|null $value): string
    {
        $text = preg_replace('/[\r\n\t]+/', ' ', (string) $value) ?? '';
        $text = preg_replace('/ {4,}/', '   ', $text) ?? '';
        $text = trim($text);

        return $text === '' ? '-' : $text;
    }
}
