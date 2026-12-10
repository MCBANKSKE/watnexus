<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.url', 'https://wat-nexus.com');
        config()->set('services.whatsapp.app_id', '1454346040084054');
    }

    public function test_home_page_has_complete_share_tags_on_the_real_domain(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach ([
            '<link rel="canonical" href="https://wat-nexus.com/">',
            '<meta property="og:url" content="https://wat-nexus.com/">',
            '<meta property="og:image" content="https://wat-nexus.com/assets/images/social/og-image.jpg">',
            '<meta property="og:image:width" content="1200">',
            '<meta property="og:image:height" content="630">',
            '<meta property="og:type" content="website">',
            '<meta property="og:site_name" content="',
            '<meta property="fb:app_id" content="1454346040084054">',
            '<meta name="twitter:card" content="summary_large_image">',
            '<link rel="apple-touch-icon" sizes="180x180"',
            '"@type":"SoftwareApplication"',
        ] as $tag) {
            $this->assertStringContainsString($tag, $html);
        }

        // Escaped exactly once.
        $this->assertStringContainsString('<title>WatNexus — WhatsApp Business messaging, OTP &amp; bulk campaigns</title>', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertSame(1, substr_count($html, '<title>'));
        $this->assertSame(1, substr_count($html, 'name="description"'));
    }

    public function test_share_assets_exist_with_the_right_sizes(): void
    {
        [$w, $h] = getimagesize(public_path('assets/images/social/og-image.jpg'));
        $this->assertSame([1200, 630], [$w, $h]);
        $this->assertLessThan(300 * 1024, filesize(public_path('assets/images/social/og-image.jpg')), 'WhatsApp skips large preview images');

        foreach (['favicon.ico', 'favicon-32x32.png', 'apple-touch-icon.png', 'android-chrome-512x512.png', 'site.webmanifest'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        $this->assertSame([180, 180], array_slice(getimagesize(public_path('apple-touch-icon.png')), 0, 2));
    }

    public function test_pages_get_their_own_title_description_and_robots(): void
    {
        $this->get('/docs/otp')->assertOk()
            ->assertSee('<link rel="canonical" href="https://wat-nexus.com/docs/otp">', false)
            ->assertSee('<meta property="og:description" content="Send and verify one-time passcodes.">', false);

        $this->get('/login')->assertSee('<meta name="robots" content="index, follow', false);
        $this->get('/forgot-password')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_robots_and_sitemap(): void
    {
        $this->app['env'] = 'production';
        $this->get('/robots.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /admin')
            ->assertSee('Sitemap: https://wat-nexus.com/sitemap.xml');

        $this->app['env'] = 'local';
        $this->assertStringContainsString("Disallow: /\n", $this->get('/robots.txt')->getContent());

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<loc>https://wat-nexus.com/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://wat-nexus.com/docs/otp</loc>', $xml);
        $this->assertStringContainsString('<loc>https://wat-nexus.com/privacy-policy</loc>', $xml);
    }
}
