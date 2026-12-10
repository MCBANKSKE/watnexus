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
                'Disallow: /team/',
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

        $view = fn (string $name) => @filemtime(resource_path("views/{$name}.blade.php")) ?: null;

        $urls = [
            ['loc' => $base.'/', 'priority' => '1.0', 'changefreq' => 'weekly', 'lastmod' => $view('welcome')],
            ['loc' => '/whatsapp-pricing', 'priority' => '0.9', 'changefreq' => 'monthly', 'lastmod' => max($view('whatsapp-pricing'), @filemtime(config_path('whatsapp_pricing.php')) ?: 0) ?: null],
            ['loc' => route('register', absolute: false), 'priority' => '0.8', 'changefreq' => 'monthly', 'lastmod' => $view('auth/register')],
            ['loc' => route('login', absolute: false), 'priority' => '0.4', 'changefreq' => 'yearly', 'lastmod' => $view('auth/login')],
            ['loc' => '/contact', 'priority' => '0.5', 'changefreq' => 'yearly', 'lastmod' => $view('contact')],
        ];

        foreach (config('docs', []) as $pages) {
            if (! is_array($pages)) {
                continue;
            }
            foreach ($pages as $slug => $page) {
                if (is_array($page) && isset($page['title'])) {
                    $urls[] = ['loc' => route('docs.show', $slug, absolute: false), 'priority' => '0.7', 'changefreq' => 'monthly', 'lastmod' => @filemtime(base_path($page['file'] ?? '')) ?: null];
                }
            }
        }

        foreach (['/privacy-policy', '/terms-of-service', '/data-deletion'] as $legal) {
            $urls[] = ['loc' => $legal, 'priority' => '0.3', 'changefreq' => 'yearly', 'lastmod' => $view(ltrim($legal, '/'))];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $loc = str_starts_with($url['loc'], 'http') ? $url['loc'] : $base.'/'.ltrim($url['loc'], '/');
            $lastmod = ! empty($url['lastmod']) ? '<lastmod>'.date('Y-m-d', $url['lastmod']).'</lastmod>' : '';
            $xml .= '  <url><loc>'.e($loc).'</loc>'.$lastmod.'<changefreq>'.$url['changefreq'].'</changefreq><priority>'.$url['priority'].'</priority></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
