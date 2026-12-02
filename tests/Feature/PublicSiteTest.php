<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every public page uses the same site layout (header, footer, styles).
     */
    public function test_all_guest_pages_share_the_site_layout(): void
    {
        foreach (['/', '/contact', '/privacy-policy', '/terms-of-service', '/data-deletion', '/login', '/register', '/forgot-password', '/reset-password/token?email=a@b.test', '/docs/introduction'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('class="site-header"', false)
                ->assertSee('class="site-footer"', false)
                ->assertDontSee('Laravel');
        }
    }

    public function test_onboarding_pages_share_the_site_layout(): void
    {
        $user = User::factory()->unverified()->create(['is_superadmin' => true]);

        $this->actingAs($user)->get('/company-setup')
            ->assertOk()
            ->assertSee('class="site-header"', false)
            ->assertSee('Company details');

        $this->actingAs($user)->get('/email/verify')
            ->assertOk()
            ->assertSee('class="site-header"', false)
            ->assertSee('Resend verification email');
    }

    public function test_home_page_renders_with_3d_hero(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-hero-3d', false)
            ->assertSee('Get started')
            ->assertSee(route('docs.index'));
    }

    public function test_docs_index_redirects_to_first_page(): void
    {
        $this->get('/docs')->assertRedirect(route('docs.show', 'introduction'));
    }

    public function test_every_documentation_page_renders(): void
    {
        foreach (config('docs') as $pages) {
            foreach ($pages as $slug => $meta) {
                $this->get(route('docs.show', $slug))
                    ->assertOk()
                    ->assertSee($meta['title'])
                    ->assertSee('On this page');
            }
        }
    }

    public function test_internal_doc_links_point_to_existing_pages(): void
    {
        $slugs = collect(config('docs'))->flatMap(fn ($pages) => array_keys($pages))->all();

        foreach (glob(resource_path('docs/*.md')) as $file) {
            preg_match_all('#\]\(/docs/([a-z0-9-]+)#', file_get_contents($file), $m);
            foreach ($m[1] as $linked) {
                $this->assertContains($linked, $slugs, basename($file)." links to missing page /docs/{$linked}");
            }
        }
    }

    public function test_unknown_doc_page_is_404(): void
    {
        $this->get('/docs/does-not-exist')->assertNotFound();
    }
}
