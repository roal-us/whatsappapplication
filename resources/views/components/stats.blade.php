@props(['items'])
<dl {{ $attributes->class('stats') }}>
    @foreach ($items as $label => $value)
        <div class="stat"><dt>{{ $label }}</dt><dd>{{ is_int($value) ? number_format($value) : $value }}</dd></div>
    @endforeach
</dl>
