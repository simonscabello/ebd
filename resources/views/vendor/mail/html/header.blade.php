@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
{{-- PNG porque o Gmail não mostra SVG; gerado por docs/brand/gerar-assets.mjs. --}}
<img src="{{ asset('brand/email-simbolo.png') }}?v=peixe" class="logo" width="40" height="40" alt="">
<span class="wordmark">{!! $slot !!}</span>
</a>
</td>
</tr>
