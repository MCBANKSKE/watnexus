<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\SuperAdmin\Registry;
use App\SuperAdmin\Resource;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ResourceController extends Controller
{
    public function index(Request $request, string $resource)
    {
        $r = Registry::resolve($resource);
        $filters = $request->only(array_merge(['search'], array_keys($r->filters())));
        $q = $r->query();

        if (filled($filters['search'] ?? null)) {
            $r->search($q, trim($filters['search']));
        }
        foreach ($r->filters() as $key => $f) {
            if (filled($filters[$key] ?? null)) {
                ($f['apply'])($q, $filters[$key]);
            }
        }
        $r->sort($q);

        return Inertia::render('SuperAdmin/Index', [
            'resource' => $this->meta($r),
            'columns' => $r->columns(),
            'filterDefs' => collect($r->filters())->map(fn ($f, $k) => ['key' => $k, 'label' => $f['label'], 'options' => collect($f['options'])->map(fn ($l, $v) => ['value' => (string) $v, 'label' => $l])->values()])->values(),
            'bulkActions' => $r->bulkActions(),
            'filters' => $filters,
            'rows' => $q->paginate(25)->withQueryString()->through(fn ($m) => ['id' => $m->getKey()] + $r->row($m)),
        ]);
    }

    public function show(string $resource, string $id)
    {
        $r = Registry::resolve($resource);
        abort_unless($r->hasDetail, 404);
        $m = $r->find($id);

        return Inertia::render('SuperAdmin/Show', [
            'resource' => $this->meta($r),
            'id' => $m->getKey(),
            'detail' => $r->detail($m),
            'actions' => array_values($r->actions($m)),
            'editable' => $r->fields($m) !== null,
        ]);
    }

    public function create(string $resource)
    {
        $r = Registry::resolve($resource);
        abort_unless($r->creatable, 404);

        return Inertia::render('SuperAdmin/Form', ['resource' => $this->meta($r), 'id' => null, 'fields' => $r->fields(null)]);
    }

    public function store(Request $request, string $resource)
    {
        $r = Registry::resolve($resource);
        abort_unless($r->creatable, 404);
        $m = $r->save(null, $request);

        return redirect($r->hasDetail ? "/super-admin/{$resource}/{$m->getKey()}" : "/super-admin/{$resource}")->with('success', "{$r->singular} created");
    }

    public function edit(string $resource, string $id)
    {
        $r = Registry::resolve($resource);
        $m = $r->find($id);
        $fields = $r->fields($m) ?? abort(404);

        return Inertia::render('SuperAdmin/Form', ['resource' => $this->meta($r), 'id' => $m->getKey(), 'fields' => $fields]);
    }

    public function update(Request $request, string $resource, string $id)
    {
        $r = Registry::resolve($resource);
        $m = $r->find($id);
        abort_if($r->fields($m) === null, 404);
        $r->save($m, $request);

        return redirect($r->hasDetail ? "/super-admin/{$resource}/{$m->getKey()}" : "/super-admin/{$resource}")->with('success', "{$r->singular} saved");
    }

    public function action(Request $request, string $resource, string $id, string $action)
    {
        $r = Registry::resolve($resource);
        $m = $r->find($id);
        abort_unless(collect($r->actions($m))->contains('key', $action), 403, 'This action is not available.');
        $result = $r->act($m, $action, $request);

        return is_string($result) ? back()->with('success', $result) : $result;
    }

    public function bulk(Request $request, string $resource, string $action)
    {
        $r = Registry::resolve($resource);
        abort_unless(collect($r->bulkActions())->contains('key', $action), 404);
        $ids = (array) $request->validate(['ids' => ['required', 'array', 'max:500']])['ids'];

        return back()->with('success', $r->bulk($action, $ids, $request));
    }

    protected function meta(Resource $r): array
    {
        return ['slug' => $r->slug, 'title' => $r->title, 'singular' => $r->singular, 'description' => $r->description, 'creatable' => $r->creatable, 'hasDetail' => $r->hasDetail];
    }
}
