@props(['value', 'label' => null])
@php
    $tone = match (true) {
        in_array($value, ['completed', 'delivered', 'read', 'ready', 'ok', 'active'], true) => 'good',
        in_array($value, ['processing', 'queued', 'sent', 'accepted', 'validated', 'scheduled'], true) => 'info',
        in_array($value, ['paused', 'uncertain', 'qr', 'warning'], true) => 'warn',
        in_array($value, ['failed', 'rejected', 'disconnected', 'auth_failure', 'down'], true) => 'bad',
        default => '',
    };
    $names = ['ok' => 'Healthy', 'warning' => 'Attention', 'down' => 'Problem', 'ready' => 'Connected'];
@endphp
<span {{ $attributes->class(['status', $tone]) }}>{{ $label ?? $names[$value] ?? ucfirst(str_replace('_', ' ', $value)) }}</span>
