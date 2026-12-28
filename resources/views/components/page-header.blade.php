@props(['title', 'text' => null])
<div class="page-header">
    <div><h1>{{ $title }}</h1>@if ($text)<p>{{ $text }}</p>@endif</div>
    @if (trim($slot) !== '')<div class="page-actions">{{ $slot }}</div>@endif
</div>
