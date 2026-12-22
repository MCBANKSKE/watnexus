<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Every link in the sidebar menu must point at a real page. */
class NavLinksTest extends TestCase
{
    public function test_every_sidebar_link_has_a_route(): void
    {
        preg_match_all("/href: '([^']+)'/", file_get_contents(resource_path('js/lib/nav.js')), $m);
        $this->assertNotEmpty($m[1]);

        $uris = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods()))
            ->map(fn ($r) => '#^'.preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($r->uri(), '#')).'$#');

        foreach ($m[1] as $href) {
            $path = trim($href, '/') ?: '/';
            $this->assertTrue($uris->contains(fn ($p) => preg_match($p, $path)), "Sidebar link {$href} has no route");
        }
    }
}
