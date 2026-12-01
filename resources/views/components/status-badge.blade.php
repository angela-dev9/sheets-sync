@props(['status'])
@php
    // Accepts a SyncStatus enum (models) or its string value (stored run details).
    $status = $status instanceof \App\Enums\SyncStatus ? $status->value : $status;
    $styles = [
        'success' => ['bg-emerald-50 text-emerald-700 ring-emerald-600/15', 'bg-emerald-500'],
        'partial' => ['bg-amber-50 text-amber-800 ring-amber-600/20', 'bg-amber-500'],
        'failed' => ['bg-red-50 text-red-700 ring-red-600/15', 'bg-red-500'],
        'running' => ['bg-brand-50 text-brand-700 ring-brand-600/20', null],
        'queued' => ['bg-slate-100 text-slate-700 ring-slate-500/20', null],
    ];
    [$style, $dot] = $styles[$status] ?? $styles['queued'];
@endphp
@if ($status)
    <span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold tracking-normal ring-1 ring-inset whitespace-nowrap', $style]) }}>
        @if (in_array($status, ['running', 'queued']))
            <svg class="size-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" stroke-opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        @elseif ($dot)
            <span class="size-1.5 rounded-full {{ $dot }}" aria-hidden="true"></span>
        @endif
        {{ ucfirst($status) }}
    </span>
@else
    <span class="text-xs font-normal text-slate-400">never synced</span>
@endif
