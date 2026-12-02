<?php

namespace App\Filament\SuperAdmin\Support;

use Closure;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Support\HtmlString;

/**
 * Read-only, scrollable, pretty-printed JSON block for infolists.
 */
class JsonEntry
{
    public static function make(string $name, Closure $value): TextEntry
    {
        return TextEntry::make($name)
            ->hiddenLabel()
            ->state(fn ($record) => json_encode($value($record), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->formatStateUsing(fn (?string $state) => new HtmlString(
                '<pre style="margin:0;max-height:32rem;overflow:auto;padding:1rem;border-radius:.75rem;background:#0c1714;color:#d7f5e5;font-size:.8rem;line-height:1.55;white-space:pre;">'
                .e($state ?? 'null').'</pre>'
            ));
    }
}
