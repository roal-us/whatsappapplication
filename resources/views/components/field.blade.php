@props(['label', 'for' => null, 'help' => null, 'required' => false])
<div {{ $attributes }}>
    <label class="form-label {{ $required ? 'required' : '' }}" @if($for) for="{{ $for }}" @endif>{{ $label }}</label>
    {{ $slot }}
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
