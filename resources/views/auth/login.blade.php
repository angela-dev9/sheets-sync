<!DOCTYPE html>
<html lang="en" class="h-full bg-canvas">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in · {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="h-full font-sans text-slate-800 antialiased">
<div class="flex min-h-full">
    {{-- Brand panel --}}
    <div class="relative hidden w-[44%] max-w-xl flex-col justify-between overflow-hidden bg-rail p-12 text-white lg:flex">
        <div class="pointer-events-none absolute -top-32 -right-32 size-96 rounded-full bg-brand-600/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-40 -left-24 size-96 rounded-full bg-brand-500/20 blur-3xl"></div>

        <div class="relative flex items-center gap-3">
            <span class="grid size-12 place-items-center rounded-2xl bg-linear-to-br from-brand-500 to-brand-700 shadow-lg shadow-brand-900/40 ring-1 ring-white/10"><x-icon name="sheet" class="size-6"/></span>
            <span class="text-lg font-semibold">{{ config('app.name') }}</span>
        </div>

        <div class="relative">
            <h2 class="text-3xl leading-tight font-semibold tracking-tight">Google Sheets → MySQL,<br>every day, automatically.</h2>
            <ul class="mt-8 space-y-4 text-sm text-slate-300">
                @foreach (['Map any sheet columns to database tables and columns', 'Columns matched by header name, in any order', 'New columns are added to MySQL automatically'] as $point)
                    <li class="flex items-center gap-3"><span class="grid size-7 place-items-center rounded-full bg-white/10 text-brand-300"><x-icon name="check-circle" class="size-4"/></span> {{ $point }}</li>
                @endforeach
            </ul>
        </div>

        <p class="relative text-xs text-slate-500">Laravel · MySQL · Google Sheets API</p>
    </div>

    {{-- Form --}}
    <div class="flex flex-1 items-center justify-center px-6 py-12">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="grid size-11 place-items-center rounded-2xl bg-linear-to-br from-brand-500 to-brand-700 text-white"><x-icon name="sheet" class="size-6"/></span>
                <span class="text-lg font-semibold text-slate-900">{{ config('app.name') }}</span>
            </div>
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Welcome back</h1>
            <p class="mt-1 text-sm text-slate-500">Log in to manage your spreadsheet syncs.</p>

            <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
                @csrf
                <div>
                    <label for="email" class="label">E-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="input" placeholder="you@example.com">
                    @error('email')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="label">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password" class="input" placeholder="••••••••">
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="remember" value="1" class="checkbox"> Remember me</label>
                <button class="btn-primary w-full py-3">Log in</button>
            </form>
            <p class="mt-8 text-center text-xs text-slate-500">Create a user with <code class="code">php artisan sheets:admin you@example.com</code></p>
        </div>
    </div>
</div>
</body>
</html>
