@props(['status', 'label', 'count' => null])
@php
    $tone = match($status) {
        'parsed', 'processed', 'trip_created', 'completed' => 'success',
        'pending_data', 'pending_send', 'response_received' => 'warning',
        'failed' => 'danger',
        'stored', 'matched', 'sending', 'sent', 'processing' => 'info',
        default => 'neutral',
    };
@endphp
<span {{ $attributes->class(['dc-badge', 'dc-tone-'.$tone]) }}><span class="dc-status-dot" aria-hidden="true"></span>{{ $label }}@if($count !== null)<span class="dc-count">{{ $count }}</span>@endif</span>
