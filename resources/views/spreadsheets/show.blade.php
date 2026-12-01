<x-layouts.app :title="$spreadsheet->name" :back="route('spreadsheets.index')" back-label="Spreadsheets">
    <x-slot:heading>
        <span class="truncate">{{ $spreadsheet->name }}</span>
        <x-status-badge :status="$spreadsheet->last_sync_status"/>
    </x-slot:heading>
    <x-slot:subtitle>
        <span class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <a href="{{ $spreadsheet->url() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-mono text-xs hover:text-brand-600">{{ $spreadsheet->google_id }} <x-icon name="external" class="size-3"/><span class="sr-only">(opens Google Sheets)</span></a>
            <span class="inline-flex items-center gap-1"><x-icon name="clock" class="size-3.5 text-slate-400"/> Last sync: {{ $spreadsheet->last_synced_at?->diffForHumans() ?? 'never' }}</span>
        </span>
    </x-slot:subtitle>
    <x-slot:actions>
        <form method="POST" action="{{ route('spreadsheets.sync', $spreadsheet) }}">@csrf
            <button class="btn-primary"><x-icon name="sync"/> Sync now</button>
        </form>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @forelse ($spreadsheet->tabs as $tab)
                <section class="card" aria-labelledby="tab-{{ $tab->id }}">
                    <div class="card-header">
                        <div class="flex items-center gap-3">
                            <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="sheet"/></span>
                            <div>
                                <h2 id="tab-{{ $tab->id }}" class="flex items-center gap-2 font-semibold text-slate-900">
                                    {{ $tab->name }}
                                    @unless ($tab->is_active)<span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-500">paused</span>@endunless
                                </h2>
                                <p class="text-xs text-slate-500">Header row {{ $tab->header_row }} · {{ $tab->mappings->count() }} {{ \Illuminate\Support\Str::plural('mapping', $tab->mappings->count()) }}</p>
                            </div>
                        </div>
                        <div class="relative flex items-center gap-2" x-data="{ edit: false }">
                            <button type="button" class="btn-ghost btn-sm" @click="edit = !edit" :aria-expanded="edit"><x-icon name="settings" class="size-3.5"/> Tab settings</button>
                            <a href="{{ route('mappings.create', $tab) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="size-3.5"/> Map to table</a>
                            <div x-show="edit" x-cloak x-transition.origin.top.right @click.outside="edit = false" class="absolute top-full right-0 z-20 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl shadow-slate-900/10">
                                <form method="POST" action="{{ route('tabs.update', $tab) }}" class="space-y-3">
                                    @csrf @method('PUT')
                                    <div>
                                        <label class="label" for="hr-{{ $tab->id }}">Header row</label>
                                        <input id="hr-{{ $tab->id }}" type="number" min="1" name="header_row" value="{{ $tab->header_row }}" class="input">
                                        <p class="hint">Data starts on the next row.</p>
                                    </div>
                                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="checkbox" @checked($tab->is_active)> Active</label>
                                    <button class="btn-primary btn-sm w-full">Save</button>
                                </form>
                                <form method="POST" action="{{ route('tabs.destroy', $tab) }}" class="mt-2" onsubmit="return confirm('Remove this tab and its mappings from the configuration? Synced data is kept.')">
                                    @csrf @method('DELETE')
                                    <button class="btn-danger btn-sm w-full"><x-icon name="trash" class="size-3.5"/> Remove tab</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    @forelse ($tab->mappings as $mapping)
                        <div class="border-b border-slate-100 px-6 py-4 last:border-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2 text-sm">
                                    <span class="grid size-7 place-items-center rounded-lg bg-slate-100 text-slate-500"><x-icon name="arrow" class="size-3.5"/></span>
                                    <a href="{{ route('data.show', app(\App\Services\Sheets\SchemaManager::class)->physicalTable($mapping->target_table)) }}" class="font-mono font-semibold text-slate-900 hover:text-brand-600">{{ $mapping->target_table }}</a>
                                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">{{ $mapping->sync_mode->value }}</span>
                                    @if ($mapping->prune_missing)<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600">prune missing</span>@endif
                                    @unless ($mapping->is_active)<span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">paused</span>@endunless
                                </div>
                                <div class="flex items-center gap-1">
                                    <a href="{{ route('mappings.edit', $mapping) }}" class="btn-ghost btn-sm"><x-icon name="edit" class="size-3.5"/> Edit</a>
                                    <form method="POST" action="{{ route('mappings.purge', $mapping) }}" onsubmit="return confirm('Delete all rows this mapping wrote to {{ $mapping->target_table }}? They are re-created on the next sync.')">@csrf
                                        <button class="btn-ghost btn-sm" title="Delete the rows this mapping wrote">Delete synced rows</button>
                                    </form>
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                @foreach ($mapping->columns as $c)
                                    <span @class(['inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs', 'border-amber-200 bg-amber-50/60' => $c->is_key, 'border-slate-200 bg-slate-50' => ! $c->is_key])>
                                        @if ($c->is_key)<x-icon name="key" class="size-3 text-amber-500" title="key column"/><span class="sr-only">key</span>@endif
                                        <span class="text-slate-600">{{ $c->source_column }}</span>
                                        <span class="text-slate-300">→</span>
                                        <span class="font-mono font-medium text-slate-900">{{ $c->target_column }}</span>
                                        <span class="text-slate-400">{{ $c->data_type->value }}</span>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-10 text-center text-sm text-slate-500">
                            This tab is not mapped to any table yet.
                            <a href="{{ route('mappings.create', $tab) }}" class="link">Create a mapping</a>
                        </div>
                    @endforelse
                </section>
            @empty
                <div class="card card-body py-14 text-center text-sm text-slate-500">No tabs configured yet. Add one on the right.</div>
            @endforelse
        </div>

        <aside class="space-y-6">
            <section class="card" x-data="{ tabs: [], loading: true, error: null }"
                     x-init="axios.get('{{ route('spreadsheets.google-tabs', $spreadsheet) }}').then(r => tabs = r.data.tabs).catch(e => error = e.response?.data?.message ?? e.message).finally(() => loading = false)">
                <div class="card-header"><h2 class="font-semibold text-slate-900">Add a tab</h2></div>
                <form method="POST" action="{{ route('tabs.store', $spreadsheet) }}" class="card-body space-y-4">
                    @csrf
                    <div>
                        <label for="tab-name" class="label">Tab name</label>
                        <input id="tab-name" name="name" list="google-tabs" value="{{ old('name') }}" required class="input" placeholder="e.g. Sheet1">
                        <datalist id="google-tabs"><template x-for="t in tabs" :key="t"><option :value="t"></option></template></datalist>
                        <p class="hint" x-show="loading">Loading tabs from Google…</p>
                        <p class="hint" x-show="!loading && tabs.length" x-cloak>Tabs in this file: <span class="font-medium text-slate-700" x-text="tabs.join(', ')"></span></p>
                        <p class="error" x-show="error" x-text="error" x-cloak></p>
                    </div>
                    <div>
                        <label for="tab-header" class="label">Header row</label>
                        <input id="tab-header" name="header_row" type="number" min="1" value="{{ old('header_row', 1) }}" class="input">
                    </div>
                    <button class="btn-primary w-full"><x-icon name="plus"/> Add tab</button>
                </form>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold text-slate-900">Settings</h2></div>
                <form method="POST" action="{{ route('spreadsheets.update', $spreadsheet) }}" class="card-body space-y-4">
                    @csrf @method('PUT')
                    <div>
                        <label for="s-name" class="label">Display name</label>
                        <input id="s-name" name="name" value="{{ old('name', $spreadsheet->name) }}" class="input">
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="checkbox" @checked($spreadsheet->is_active)> Include in the daily sync</label>
                    <button class="btn-secondary w-full">Save</button>
                </form>
                <form method="POST" action="{{ route('spreadsheets.destroy', $spreadsheet) }}" class="border-t border-slate-100 px-6 py-4" x-data="{ purge: false }" onsubmit="return confirm('Remove this spreadsheet from the configuration?')">
                    @csrf @method('DELETE')
                    <label class="mb-3 flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="purge" value="1" class="checkbox" x-model="purge"> Also delete the rows it synced</label>
                    <button class="btn-danger w-full"><x-icon name="trash"/> Remove spreadsheet</button>
                </form>
            </section>

            <section class="card overflow-hidden">
                <div class="card-header"><h2 class="font-semibold text-slate-900">Recent runs</h2></div>
                <ul class="divide-y divide-slate-100 text-sm">
                    @forelse ($runs as $run)
                        <li class="flex items-center justify-between px-6 py-3 transition hover:bg-brand-50/40">
                            <a href="{{ route('runs.show', $run) }}" class="link">#{{ $run->id }}</a>
                            <span class="text-slate-500">{{ $run->created_at->diffForHumans() }}</span>
                            <x-status-badge :status="$run->status"/>
                        </li>
                    @empty
                        <li class="px-6 py-4 text-slate-500">No runs yet.</li>
                    @endforelse
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.app>
