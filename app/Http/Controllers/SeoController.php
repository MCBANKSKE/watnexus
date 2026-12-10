<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt and sitemap.xml, built from APP_URL so they always
 * point at the live domain.
 */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $base = rtrim((string) config('app.url'), '/');

        $lines = app()->environment('production')
            ? [
                'User-agent: *',
                'Allow: /',
                'Disallow: /admin',
                'Disallow: /super-admin',
                'Disallow: /customer',
                'Disallow: /api/',
                'Disallow: /whatsapp/',
                'Disallow: /company-setup',
                'Disallow: /email/',
                'Disallow: /media/',
                'Disallow: /impersonate/',
                'Disallow: /install.php',
                '',
                "Sitemap: {$base}/sitemap.xml",
            ]
            // Keep staging and local copies out of search engines.
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $base = rtrim((string) config('app.url'), '/');

        $urls = [
            ['loc' => $base.'/', 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['loc' => route('register', absolute: false), 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => route('login', absolute: false), 'priority' => '0.5', 'changefreq' => 'yearly'],
            ['loc' => '/whatsapp-pricing', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => '/contact', 'priority' => '0.5', 'changefreq' => 'yearly'],
        ];

        foreach (config('docs', []) as $pages) {
            if (! is_array($pages)) {
                continue;
            }
            foreach ($pages as $slug => $page) {
                if (is_array($page) && isset($page['title'])) {
                    $urls[] = ['loc' => route('docs.show', $slug, absolute: false), 'priority' => '0.7', 'changefreq' => 'monthly'];
                }
            }
        }

        foreach (['/privacy-policy', '/terms-of-service', '/data-deletion'] as $legal) {
            $urls[] = ['loc' => $legal, 'priority' => '0.3', 'changefreq' => 'yearly'];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $loc = str_starts_with($url['loc'], 'http') ? $url['loc'] : $base.'/'.ltrim($url['loc'], '/');
            $xml .= '  <url><loc>'.e($loc).'</loc><changefreq>'.$url['changefreq'].'</changefreq><priority>'.$url['priority'].'</priority></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
