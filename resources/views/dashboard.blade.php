<x-layouts.app title="Dashboard">
    <x-slot:subtitle>
        @if ($nextRun)
            Next automatic sync: <span class="font-medium text-slate-700">{{ $nextRun->format('D, M j · H:i') }}</span> ({{ $nextRun->timezoneName }}, {{ $nextRun->diffForHumans() }})
        @else
            The daily schedule is disabled (<code class="code">SHEETS_SYNC_ENABLED=false</code>).
        @endif
    </x-slot:subtitle>
    <x-slot:actions>
        <form method="POST" action="{{ route('spreadsheets.sync-all') }}">@csrf
            <button class="btn-primary"><x-icon name="sync"/> Sync all now</button>
        </form>
    </x-slot:actions>

    @if (! $serviceAccount && ! $demoMode)
        <div class="mb-6 flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
            <x-icon name="warning" class="mt-0.5 size-5 text-amber-500"/>
            <div>
                <p class="font-semibold">Google credentials are not configured yet.</p>
                <p class="mt-1">Create a service-account key (see <span class="font-medium">docs/GOOGLE_API_SETUP.md</span>) and upload it on the <a class="link" href="{{ route('settings') }}">Settings</a> page.</p>
            </div>
        </div>
    @endif

    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Active spreadsheets', $stats['spreadsheets'], 'sheet', 'bg-brand-50 text-brand-600'],
            ['Active table mappings', $stats['mappings'], 'link', 'bg-sky-50 text-sky-600'],
            ['Target tables', $stats['tables'], 'database', 'bg-violet-50 text-violet-600'],
            ['Rows written (24h)', number_format($stats['rows_24h']), 'activity', 'bg-emerald-50 text-emerald-600'],
        ] as [$label, $value, $icon, $tint])
            <div class="card card-body flex items-center gap-4">
                <span class="grid size-12 shrink-0 place-items-center rounded-2xl {{ $tint }}"><x-icon :name="$icon" class="size-6"/></span>
                <div>
                    <dt class="text-sm text-slate-500">{{ $label }}</dt>
                    <dd class="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $value }}</dd>
                </div>
            </div>
        @endforeach
    </dl>

    @if ($failing->isNotEmpty())
        <div class="card mt-6 border-red-200">
            <div class="card-header"><h2 class="flex items-center gap-2 font-semibold text-red-700"><x-icon name="alert-circle" class="size-5"/> Needs attention</h2></div>
            <ul class="divide-y divide-slate-100">
                @foreach ($failing as $s)
                    <li class="flex items-center justify-between px-6 py-3 text-sm">
                        <a class="link" href="{{ route('spreadsheets.show', $s) }}">{{ $s->name }}</a>
                        <span class="flex items-center gap-3 text-slate-500">last sync {{ $s->last_synced_at?->diffForHumans() }} <x-status-badge :status="$s->last_sync_status"/></span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mt-6 overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="font-semibold text-slate-900">Recent syncs</h2>
                <p class="text-xs text-slate-500">The latest automatic and manual runs</p>
            </div>
            <a href="{{ route('runs.index') }}" class="btn-secondary btn-sm">View all <x-icon name="arrow" class="size-3.5"/></a>
        </div>
        @include('runs._table', ['runs' => $runs])
    </div>
</x-layouts.app>
