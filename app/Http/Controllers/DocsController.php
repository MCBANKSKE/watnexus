<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Public documentation rendered from Markdown files (see config/docs.php).
 */
class DocsController extends Controller
{
    public function index()
    {
        return redirect()->route('docs.show', array_key_first($this->pages()));
    }

    public function show(string $page)
    {
        $pages = $this->pages();

        abort_unless(isset($pages[$page]), 404);

        $meta = $pages[$page];
        $path = base_path($meta['file']);
        abort_unless(is_file($path), 404);

        [$html, $toc, $title] = Cache::remember(
            'docs:'.$page.':'.filemtime($path),
            now()->addDay(),
            fn () => $this->render((string) file_get_contents($path))
        );

        $slugs = array_keys($pages);
        $index = array_search($page, $slugs, true);

        return view('docs.show', [
            'slug' => $page,
            'meta' => $meta,
            'title' => $title ?: $meta['title'],
            'html' => $html,
            'toc' => $toc,
            'groups' => config('docs'),
            'group' => $meta['group'],
            'previous' => $index > 0 ? ['slug' => $slugs[$index - 1]] + $pages[$slugs[$index - 1]] : null,
            'next' => $index < count($slugs) - 1 ? ['slug' => $slugs[$index + 1]] + $pages[$slugs[$index + 1]] : null,
        ]);
    }

    /**
     * Flatten config groups into slug => meta (with group name).
     *
     * @return array<string, array<string, string>>
     */
    protected function pages(): array
    {
        $pages = [];

        foreach (config('docs') as $group => $items) {
            foreach ($items as $slug => $meta) {
                $pages[$slug] = $meta + ['group' => $group];
            }
        }

        return $pages;
    }

    /**
     * Render Markdown, add heading anchors, rewrite links between docs and
     * collect a table of contents.
     *
     * @return array{0: string, 1: array<int, array{id: string, text: string, level: int}>, 2: string|null}
     */
    protected function render(string $markdown): array
    {
        // Links between the two repository docs point at their /docs pages.
        $markdown = str_replace(
            ['](api-documentation.md)', '](whatsapp-cloud-setup.md)'],
            ['](/docs/api-reference)', '](/docs/self-hosting)'],
            $markdown
        );

        $html = Str::markdown($markdown, [
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        // The first H1 becomes the page title.
        $title = null;
        $html = preg_replace_callback('/<h1>(.*?)<\/h1>/s', function ($m) use (&$title) {
            $title ??= trim(strip_tags($m[1]));

            return '';
        }, $html, 1);

        $toc = [];
        $used = [];
        $html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function ($m) use (&$toc, &$used) {
            $text = trim(html_entity_decode(strip_tags($m[2])));
            $id = Str::slug($text) ?: 'section';
            $base = $id;
            $n = 2;
            while (isset($used[$id])) {
                $id = $base.'-'.$n++;
            }
            $used[$id] = true;
            $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];

            return sprintf('<h%1$s id="%2$s">%3$s</h%1$s>', $m[1], $id, $m[2]);
        }, $html);

        return [$html, $toc, $title];
    }
}
