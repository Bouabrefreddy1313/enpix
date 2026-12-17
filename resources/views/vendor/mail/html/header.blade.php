@props(['url'])
{{-- En-tête des e-mails : logo EnPix (PNG : les SVG ne s'affichent pas dans Gmail / Outlook) --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/icons/logo.png" class="logo" width="149" height="48" alt="{{ config('app.name') }}">
</a>
</td>
</tr>
