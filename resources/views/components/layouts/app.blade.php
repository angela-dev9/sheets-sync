@props([
    'title' => null,          // browser tab title and default page heading
    'heading' => null,        // optional rich heading (slot), e.g. a title with a status badge
    'subtitle' => null,       // text or slot shown under the heading
    'actions' => null,        // slot: buttons/forms shown on the right of the header
    'back' => null,           // URL of the parent page (shows a back button)
    'backLabel' => null,      // name of the parent page
    'hideErrorSummary' => false,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-canvas">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|jetbrains-mono:400" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="h-full font-sans text-slate-800 antialiased">
@php
    // [route, label, icon, active route patterns] - groups are separated by a divider in the sidebar.
    $groups = [
        [['dashboard', 'Dashboard', 'dashboard', 'dashboard']],
        [
            ['spreadsheets.index', 'Spreadsheets', 'sheet', 'spreadsheets.*|mappings.*'],
            ['runs.index', 'Sync history', 'history', 'runs.*'],
            ['data.index', 'Data', 'database', 'data.*'],
        ],
        [['settings', 'Settings', 'settings', 'settings*']],
    ];
    $current = collect($groups)->flatten(1)->first(fn ($item) => request()->routeIs(...explode('|', $item[3])));
    $user = auth()->user();
    $initials = strtoupper(substr($user->name ?: $user->email, 0, 2));
    $demoMode = config('sheets.reader') === 'demo';
@endphp
<div class="min-h-full" x-data="{ menu: false }" @keydown.escape.window="menu = false">

    {{-- Sidebar (desktop) --}}
    <aside class="fixed inset-y-0 left-0 z-40 hidden w-[128px] p-3 lg:flex">
        <div class="flex w-full flex-col items-center rounded-[26px] bg-rail py-5 shadow-xl shadow-slate-900/10">
            <a href="{{ route('dashboard') }}" class="grid size-12 place-items-center rounded-2xl bg-linear-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-900/40 ring-1 ring-white/10" title="{{ config('app.name') }}">
                <x-icon name="sheet" class="size-6"/>
                <span class="sr-only">{{ config('app.name') }}</span>
            </a>

            <nav class="mt-6 flex w-full flex-1 flex-col items-center px-2" aria-label="Main">
                @foreach ($groups as $g => $items)
                    @if ($g > 0)<div class="my-3 h-px w-10 bg-white/10" role="presentation"></div>@endif
                    <div class="flex w-full flex-col gap-1">
                        @foreach ($items as [$route, $label, $icon, $pattern])
                            @php($active = request()->routeIs(...explode('|', $pattern)))
                            <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
                               @class([
                                   'group flex w-full flex-col items-center gap-1.5 rounded-2xl px-1 py-2.5 text-center text-[11px] leading-tight font-medium transition',
                                   'bg-white text-brand-600 shadow-lg shadow-slate-950/20' => $active,
                                   'text-slate-400 hover:bg-white/5 hover:text-white' => ! $active,
                               ])>
                                <span @class([
                                    'grid size-10 place-items-center rounded-full transition',
                                    'bg-brand-600 text-white shadow-md shadow-brand-600/40' => $active,
                                    'group-hover:bg-white/5' => ! $active,
                                ])><x-icon :name="$icon" class="size-5" stroke-width="1.8"/></span>
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <div class="flex w-full flex-col items-center gap-3 px-2">
                <form method="POST" action="{{ route('logout') }}" class="w-full">@csrf
                    <button class="flex w-full cursor-pointer flex-col items-center gap-1.5 rounded-2xl px-1 py-2.5 text-[11px] font-medium text-slate-400 transition hover:bg-white/5 hover:text-white">
                        <span class="grid size-10 place-items-center"><x-icon name="logout" class="size-5" stroke-width="1.8"/></span>
                        Log out
                    </button>
                </form>
                <span class="grid size-11 place-items-center rounded-full bg-brand-600 text-sm font-semibold text-white ring-4 ring-white/5" title="Signed in as {{ $user->email }}">{{ $initials }}</span>
            </div>
        </div>
    </aside>

    {{-- Navigation drawer (mobile) --}}
    <div x-show="menu" x-cloak class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="absolute inset-0 bg-slate-900/50" @click="menu = false"></div>
        <nav class="absolute inset-y-0 left-0 flex w-72 flex-col bg-rail p-4" aria-label="Mobile">
            <div class="mb-6 flex items-center justify-between">
                <span class="flex items-center gap-3 font-semibold text-white">
                    <span class="grid size-10 place-items-center rounded-xl bg-linear-to-br from-brand-500 to-brand-700"><x-icon name="sheet" class="size-5"/></span>
                    {{ config('app.name') }}
                </span>
                <button class="btn-ghost text-slate-400 hover:bg-white/5 hover:text-white" @click="menu = false" aria-label="Close menu"><x-icon name="close" class="size-5"/></button>
            </div>
            @foreach (collect($groups)->flatten(1) as [$route, $label, $icon, $pattern])
                @php($active = request()->routeIs(...explode('|', $pattern)))
                <a href="{{ route($route) }}" @class(['mb-1 flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium', 'bg-white text-brand-600' => $active, 'text-slate-300 hover:bg-white/5 hover:text-white' => ! $active])>
                    <x-icon :name="$icon" class="size-5"/> {{ $label }}
                </a>
            @endforeach
            <form method="POST" action="{{ route('logout') }}" class="mt-auto">@csrf
                <button class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-300 hover:bg-white/5 hover:text-white"><x-icon name="logout" class="size-5"/> Log out</button>
            </form>
            <p class="mt-2 truncate px-3 text-xs text-slate-500">{{ $user->email }}</p>
        </nav>
    </div>

    <div class="lg:pl-[128px]">
        {{-- Page header --}}
        <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur-md">
            <div class="flex min-h-[78px] flex-wrap items-center gap-x-4 gap-y-3 px-5 py-3.5 lg:px-10">
                <button class="btn-secondary px-2.5 lg:hidden" @click="menu = true" aria-label="Open menu"><x-icon name="menu" class="size-5"/></button>

                @if ($back)
                    <a href="{{ $back }}" class="hidden size-11 shrink-0 place-items-center rounded-xl border border-slate-200 bg-white text-slate-500 shadow-xs transition hover:border-slate-300 hover:text-slate-900 sm:grid" title="Back to {{ $backLabel }}">
                        <x-icon name="arrow-left" class="size-5"/><span class="sr-only">Back to {{ $backLabel }}</span>
                    </a>
                @elseif ($current)
                    <span class="hidden size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 ring-1 ring-brand-100 sm:grid" aria-hidden="true"><x-icon :name="$current[2]" class="size-5"/></span>
                @endif

                <div class="min-w-0 flex-1">
                    @if ($back)
                        <a href="{{ $back }}" class="text-xs font-medium text-slate-400 transition hover:text-brand-600">{{ $backLabel }} /</a>
                    @endif
                    <h1 class="flex min-w-0 items-center gap-3 text-xl font-semibold tracking-tight text-slate-900">{{ $heading ?? $title }}</h1>
                    @if ($subtitle)
                        <div class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</div>
                    @endif
                </div>

                @if ($demoMode)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-200" title="SHEETS_READER=demo - data comes from database/demo/sheets.json">
                        <span class="size-1.5 rounded-full bg-amber-500"></span> Demo data
                    </span>
                @endif

                @if ($actions)
                    <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
                @endif
            </div>
        </header>

        <main class="mx-auto max-w-[1440px] px-5 py-8 lg:px-10">
            @foreach (['success' => ['border-emerald-200 bg-emerald-50 text-emerald-800', 'check-circle', 'text-emerald-500'], 'warning' => ['border-amber-200 bg-amber-50 text-amber-900', 'warning', 'text-amber-500'], 'error' => ['border-red-200 bg-red-50 text-red-800', 'alert-circle', 'text-red-500']] as $key => [$style, $icon, $iconColor])
                @if (session($key))
                    <div class="mb-6 flex items-start gap-3 rounded-2xl border px-4 py-3.5 text-sm {{ $style }}" role="{{ $key === 'success' ? 'status' : 'alert' }}">
                        <x-icon :name="$icon" class="mt-px size-5 {{ $iconColor }}"/>
                        <p>{{ session($key) }}</p>
                    </div>
                @endif
            @endforeach
            @if ($errors->any() && ! ($hideErrorSummary ?? false))
                <div class="mb-6 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm text-red-800" role="alert">
                    <x-icon name="alert-circle" class="mt-px size-5 text-red-500"/>
                    <div>
                        <p class="font-semibold">Please fix the following:</p>
                        <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
