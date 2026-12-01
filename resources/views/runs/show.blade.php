<x-layouts.app :title="'Sync #'.$run->id" :back="route('runs.index')" back-label="Sync history">
    @unless ($run->isFinished())
        @push('head')<meta http-equiv="refresh" content="2">@endpush
    @endunless
    <x-slot:heading>Sync #{{ $run->id }} <x-status-badge :status="$run->status"/></x-slot:heading>
    <x-slot:subtitle>
        @if ($run->spreadsheet)<a class="link" href="{{ route('spreadsheets.show', $run->spreadsheet) }}">{{ $run->spreadsheet->name }}</a> · @endif
        {{ $run->triggered_by }} · {{ $run->created_at->format('Y-m-d H:i:s') }}
        @if ($run->duration()) · took {{ $run->duration() }} @endif
    </x-slot:subtitle>
    @if ($run->spreadsheet && $run->isFinished())
        <x-slot:actions>
            <form method="POST" action="{{ route('spreadsheets.sync', $run->spreadsheet) }}">@csrf<button class="btn-secondary"><x-icon name="sync"/> Run again</button></form>
        </x-slot:actions>
    @endif

    @if ($run->status === \App\Enums\SyncStatus::Queued)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3.5 text-sm text-slate-600">
            <x-icon name="clock" class="mt-px size-5 text-slate-400"/>
            <p>Waiting for a queue worker… If this does not start, make sure the worker is running
            (<code class="code">sudo systemctl status sheets-sync-worker</code> or <code class="code">php artisan queue:work</code>).</p>
        </div>
    @endif
    @if ($run->message)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3.5 text-sm text-red-800" role="alert">
            <x-icon name="alert-circle" class="mt-px size-5 text-red-500"/><p>{{ $run->message }}</p>
        </div>
    @endif

    <dl class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4">
        @foreach ([
            ['Mappings', count($run->details ?? []), 'link', 'bg-sky-50 text-sky-600'],
            ['Rows read', number_format($run->rows_read), 'download', 'bg-brand-50 text-brand-600'],
            ['Rows written', number_format($run->rows_written), 'database', 'bg-emerald-50 text-emerald-600'],
            ['Columns added', collect($run->details)->sum(fn ($d) => count($d['columns_added'] ?? [])), 'plus', 'bg-violet-50 text-violet-600'],
        ] as [$label, $value, $icon, $tint])
            <div class="card card-body flex items-center gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl {{ $tint }}"><x-icon :name="$icon" class="size-5"/></span>
                <div><dt class="text-sm text-slate-500">{{ $label }}</dt><dd class="text-2xl font-semibold tracking-tight tabular-nums text-slate-900">{{ $value }}</dd></div>
            </div>
        @endforeach
    </dl>

    <div class="card overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>Tab</th><th>Table</th><th>Mode</th><th>Status</th><th class="text-right">Read</th><th class="text-right">Written</th><th class="text-right">Skipped</th><th class="text-right">Deleted</th><th>Schema changes / notes</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($run->details ?? [] as $d)
                <tr>
                    <td class="font-medium text-slate-900">{{ $d['tab'] }}</td>
                    <td><a class="font-mono text-brand-600 hover:underline" href="{{ route('data.show', ['table' => app(\App\Services\Sheets\SchemaManager::class)->physicalTable($d['table']), 'mapping' => $d['mapping_id'] ?? null]) }}">{{ $d['table'] }}</a></td>
                    <td><span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">{{ $d['mode'] }}</span></td>
                    <td><x-status-badge :status="$d['status']"/></td>
                    <td class="text-right tabular-nums">{{ $d['rows_read'] ?? 0 }}</td>
                    <td class="text-right font-medium tabular-nums text-slate-900">{{ $d['rows_written'] ?? 0 }}</td>
                    <td class="text-right tabular-nums">{{ $d['rows_skipped'] ?? 0 }}</td>
                    <td class="text-right tabular-nums">{{ $d['rows_deleted'] ?? 0 }}</td>
                    <td class="max-w-md space-y-1 text-xs">
                        @if (! empty($d['columns_added']))
                            <p class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700"><x-icon name="plus" class="size-3"/> Added column(s): <span class="font-mono">{{ implode(', ', $d['columns_added']) }}</span></p>
                        @endif
                        @foreach ($d['warnings'] ?? [] as $w)<p class="text-amber-700">{{ $w }}</p>@endforeach
                        @if (! empty($d['error']))<p class="text-red-700">{{ $d['error'] }}</p>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-12 text-center text-slate-500">{{ $run->isFinished() ? 'No mappings were processed.' : 'Running…' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
