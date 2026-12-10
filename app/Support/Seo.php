<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Schema.org nodes for pages to add with:
 *   @push('schema'){!! \App\Support\Seo::json(\App\Support\Seo::faq($faqs)) !!}@endpush
 * The SEO partial merges them into the page's JSON-LD graph.
 */
class Seo
{
    public static function json(array $node): string
    {
        return json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    protected static function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** @param  array<int, array{q: string, a: string}>  $faqs */
    public static function faq(array $faqs): array
    {
        return [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($faq) => [
                '@type' => 'Question',
                'name' => $faq['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($faq['a'])],
            ], $faqs),
        ];
    }

    /** @param  array<int, array{0: string, 1: string}>  $items  [name, url] */
    public static function breadcrumbs(array $items): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($item, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item[0],
                'item' => str_starts_with($item[1], 'http') ? $item[1] : static::base().'/'.ltrim($item[1], '/'),
            ], $items, array_keys($items)),
        ];
    }

    /** The product with its plans as offers (prices from the plans table). */
    public static function softwareApplication(Collection $plans, string $description): array
    {
        $base = static::base();
        $offers = $plans->map(fn ($plan) => array_filter([
            '@type' => 'Offer',
            'name' => $plan->display_name,
            'price' => number_format((float) $plan->price, 2, '.', ''),
            'priceCurrency' => $plan->currency ?: 'KES',
            'description' => $plan->description,
            'url' => $base.'/register',
            'availability' => 'https://schema.org/InStock',
            'priceSpecification' => $plan->isTrial() ? null : [
                '@type' => 'UnitPriceSpecification',
                'price' => number_format((float) $plan->price, 2, '.', ''),
                'priceCurrency' => $plan->currency ?: 'KES',
                'billingDuration' => $plan->billing_interval === 'yearly' ? 'P1Y' : 'P1M',
                'unitText' => $plan->billing_interval === 'yearly' ? 'YEAR' : 'MONTH',
            ],
        ], fn ($v) => $v !== null && $v !== ''))->values()->all();

        return array_filter([
            '@type' => 'SoftwareApplication',
            '@id' => $base.'/#software',
            'name' => config('seo.site_name', 'WatNexus'),
            'url' => $base.'/',
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'WhatsApp Business messaging',
            'operatingSystem' => 'Web',
            'description' => $description,
            'image' => $base.'/assets/images/social/og-image.jpg',
            'publisher' => ['@id' => $base.'/#organization'],
            'featureList' => [
                'Official WhatsApp Business (Cloud) API',
                'Bulk WhatsApp campaigns with personalised templates',
                'WhatsApp OTP and notification API',
                'Shared team inbox with roles and reply tracking',
                'Connect a new number or the WhatsApp Business app by QR code',
                'Import WhatsApp Business app chat history and contacts',
                'Delivery and read receipts, signed webhooks',
                'Pay with M-Pesa (STK push or Paybill)',
            ],
            'offers' => $offers ?: null,
        ]);
    }

    /** A documentation article. */
    public static function article(string $title, string $description, string $url, ?int $modified = null): array
    {
        return array_filter([
            '@type' => 'TechArticle',
            'headline' => $title,
            'description' => $description,
            'url' => $url,
            'inLanguage' => config('seo.language', 'en'),
            'dateModified' => $modified ? date(DATE_ATOM, $modified) : null,
            'author' => ['@id' => static::base().'/#organization'],
            'publisher' => ['@id' => static::base().'/#organization'],
            'mainEntityOfPage' => $url,
        ]);
    }
}
