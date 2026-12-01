<x-layouts.app title="Spreadsheets" subtitle="Google Sheets files to extract. Each file has tabs, and each tab is mapped to one or more database tables.">
    <x-slot:actions>
        <form method="POST" action="{{ route('spreadsheets.sync-all') }}">@csrf<button class="btn-secondary"><x-icon name="sync"/> Sync all</button></form>
        <a href="{{ route('spreadsheets.create') }}" class="btn-primary"><x-icon name="plus"/> Add spreadsheet</a>
    </x-slot:actions>

    <div class="card overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>Name</th><th>Google ID</th><th class="text-right">Tabs</th><th class="text-right">Mappings</th><th>Last sync</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($spreadsheets as $s)
                <tr @class(['opacity-60' => ! $s->is_active])>
                    <td class="font-medium">
                        <a href="{{ route('spreadsheets.show', $s) }}" class="flex items-center gap-3 text-slate-900 hover:text-brand-600">
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="sheet"/></span>
                            {{ $s->name }}
                        </a>
                        @unless ($s->is_active)<span class="ml-12 rounded-md bg-slate-100 px-1.5 py-0.5 text-xs text-slate-500">paused</span>@endunless
                    </td>
                    <td class="align-middle"><a href="{{ $s->url() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-mono text-xs text-slate-500 hover:text-brand-600">{{ \Illuminate\Support\Str::limit($s->google_id, 22) }} <x-icon name="external" class="size-3"/><span class="sr-only">(opens Google Sheets)</span></a></td>
                    <td class="text-right align-middle tabular-nums">{{ $s->tabs_count }}</td>
                    <td class="text-right align-middle tabular-nums">{{ $s->mappings_count }}</td>
                    <td class="align-middle text-slate-500">{{ $s->last_synced_at?->diffForHumans() ?? '—' }}</td>
                    <td class="align-middle"><x-status-badge :status="$s->last_sync_status"/></td>
                    <td class="text-right align-middle">
                        <form method="POST" action="{{ route('spreadsheets.sync', $s) }}">@csrf<button class="btn-secondary btn-sm"><x-icon name="sync" class="size-3.5"/> Sync now</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-16 text-center">
                    <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-icon name="sheet" class="size-7"/></span>
                    <p class="mt-4 font-semibold text-slate-800">No spreadsheets yet</p>
                    <p class="mt-1 text-sm text-slate-500">Add one here, or import a JSON config on the <a class="link" href="{{ route('settings') }}">Settings</a> page.</p>
                    <a href="{{ route('spreadsheets.create') }}" class="btn-primary mt-5"><x-icon name="plus"/> Add spreadsheet</a>
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
