@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/android-chrome-192x192.png" class="logo" width="40" height="40" alt="{{ config('app.name', 'WatNexus') }}">
<span class="wordmark">&nbsp;Wat<span class="wordmark-accent">Nexus</span></span>
</a>
</td>
</tr>
