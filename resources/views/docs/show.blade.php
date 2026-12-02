@extends('layouts.site')

@section('title', $title.' — WatNexus Docs')
@section('description', $meta['description'] ?? 'WatNexus documentation')

@section('content')
    <div class="wrap docs">
        <aside class="docs-sidebar" aria-label="Documentation">
            <label class="sr-only" for="docs-search">Search docs</label>
            <input id="docs-search" class="docs-search" type="search" placeholder="Search docs…" data-docs-search autocomplete="off">
            <nav class="docs-nav" data-docs-nav>
                @foreach ($groups as $groupName => $items)
                    <div data-group>
                        <h5>{{ $groupName }}</h5>
                        <ul>
                            @foreach ($items as $itemSlug => $item)
                                <li data-keywords="{{ $item['keywords'] ?? '' }} {{ $item['description'] ?? '' }}">
                                    <a href="{{ route('docs.show', $itemSlug) }}" @if ($itemSlug === $slug) aria-current="page" @endif>{{ $item['title'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </aside>

        <article class="prose">
            <div class="docs-mobile-nav">
                <label class="sr-only" for="docs-jump">Jump to page</label>
                <select id="docs-jump" onchange="window.location = this.value">
                    @foreach ($groups as $groupName => $items)
                        <optgroup label="{{ $groupName }}">
                            @foreach ($items as $itemSlug => $item)
                                <option value="{{ route('docs.show', $itemSlug) }}" @selected($itemSlug === $slug)>{{ $item['title'] }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>

            <div class="docs-breadcrumb"><a href="{{ route('docs.index') }}">Docs</a> / {{ $group }}</div>
            <h1>{{ $title }}</h1>

            {!! $html !!}

            <nav class="docs-pager" aria-label="Previous and next page">
                @if ($previous)
                    <a href="{{ route('docs.show', $previous['slug']) }}"><small>Previous</small><b>← {{ $previous['title'] }}</b></a>
                @endif
                @if ($next)
                    <a class="next" href="{{ route('docs.show', $next['slug']) }}"><small>Next</small><b>{{ $next['title'] }} →</b></a>
                @endif
            </nav>
        </article>

        <aside class="docs-toc" data-toc aria-label="On this page">
            @if (count($toc) > 1)
                <h5>On this page</h5>
                @foreach ($toc as $heading)
                    <a href="#{{ $heading['id'] }}" class="is-level-{{ $heading['level'] }}">{{ $heading['text'] }}</a>
                @endforeach
            @endif
        </aside>
    </div>
@endsection
