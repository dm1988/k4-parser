@props([
    'src',
    'alt',
    'width' => 280,
])
<table class="image" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding: 8px 0 24px;">
<img src="{{ $src }}" alt="{{ $alt }}" width="{{ $width }}" style="display: block; width: {{ $width }}px; max-width: 100%; height: auto; border: 1px solid #e2e8f0; border-radius: 8px;">
</td>
</tr>
</table>
