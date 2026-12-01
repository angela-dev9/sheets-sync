<x-layouts.app :title="$mapping->exists ? 'Edit mapping' : 'New mapping'" :back="route('spreadsheets.show', $tab->spreadsheet)" :back-label="$tab->spreadsheet->name">
    <x-slot:heading>{{ $mapping->exists ? 'Edit mapping' : 'Map tab to a database table' }}</x-slot:heading>
    <x-slot:subtitle>
        Tab <span class="font-medium text-slate-700">{{ $tab->name }}</span> → database table. Columns are matched by <em>header name</em>, so their position in the sheet does not matter.
        Tables and columns that do not exist yet are created automatically on the next sync.
    </x-slot:subtitle>

    <form method="POST" action="{{ $mapping->exists ? route('mappings.update', $mapping) : route('mappings.store', $tab) }}"
          x-data="mappingEditor({{ Js::from(['columns' => $columns, 'previewUrl' => route('tabs.preview', $tab), 'headerRow' => $tab->header_row, 'mode' => old('sync_mode', $mapping->sync_mode?->value)]) }})"
          class="space-y-6">
        @csrf
        @if ($mapping->exists) @method('PUT') @endif

        <section class="card">
            <div class="card-header"><h2 class="font-semibold text-slate-900">Target table</h2></div>
            <div class="card-body grid gap-5 md:grid-cols-2">
                <div>
                    <label for="target_table" class="label">Table name</label>
                    <input id="target_table" name="target_table" list="tables" value="{{ old('target_table', $mapping->target_table) }}" required class="input font-mono" placeholder="sales" pattern="[a-z][a-z0-9_]*" autocomplete="off">
                    <datalist id="tables">@foreach ($existingTables as $t)<option value="{{ $t }}">@endforeach</datalist>
                    @error('target_table')<p class="error">{{ $message }}</p>@else<p class="hint">Lowercase letters, digits and underscores. Several files/tabs can write to the same table.</p>@enderror
                </div>
                <div>
                    <label for="sync_mode" class="label">Write mode</label>
                    <select id="sync_mode" name="sync_mode" class="input" x-model="mode">
                        @foreach ($modes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <p class="hint" x-show="mode === 'upsert'">Rows are identified by the <x-icon name="key" class="inline size-3 text-amber-500"/> key columns. Re-running never creates duplicates.</p>
                    <p class="hint" x-show="mode === 'replace'" x-cloak>Every sync deletes the rows previously written by this mapping and inserts the current sheet content.</p>
                    <p class="hint" x-show="mode === 'append'" x-cloak>Every sync inserts all rows again: a daily snapshot history (<code class="code">_synced_at</code> tells them apart).</p>
                </div>
                <div class="flex flex-wrap gap-x-6 gap-y-2 md:col-span-2">
                    <label class="flex items-center gap-2 text-sm" x-show="mode === 'upsert'">
                        <input type="checkbox" name="prune_missing" value="1" class="checkbox" @checked(old('prune_missing', $mapping->prune_missing))>
                        Delete rows that were removed from the sheet
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="skip_empty_rows" value="1" class="checkbox" @checked(old('skip_empty_rows', $mapping->skip_empty_rows ?? true))>
                        Skip empty rows
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="is_active" value="1" class="checkbox" @checked(old('is_active', $mapping->is_active ?? true))>
                        Active
                    </label>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2 class="font-semibold text-slate-900">Columns</h2>
                    <p class="text-xs text-slate-500">
                        <span x-show="headers.length" x-cloak><span x-text="headers.length"></span> columns and <span x-text="totalRows"></span> data rows found in the sheet.</span>
                        <span x-show="loading">Reading the header row…</span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn-secondary btn-sm" @click="loadHeaders(true)" :disabled="loading">
                        <x-icon name="sync" class="size-3.5"/> Load columns from sheet
                    </button>
                    <button type="button" class="btn-secondary btn-sm" @click="addRow()"><x-icon name="plus" class="size-3.5"/> Add column</button>
                </div>
            </div>

            <div x-show="error" x-cloak class="mx-6 mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                Could not read the sheet (<span x-text="error"></span>). You can still type the header names manually.
            </div>
            @error('columns')<p class="mx-6 mt-4 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ $message }}</p>@enderror

            <datalist id="sheet-headers"><template x-for="h in headers" :key="h.name"><option :value="h.name"></option></template></datalist>

            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                    <tr>
                        <th class="w-8"></th>
                        <th>Sheet column (header)</th>
                        <th></th>
                        <th>Database column</th>
                        <th>Type</th>
                        <th>Date format <span class="font-normal normal-case text-slate-400">(optional)</span></th>
                        <th class="text-center" title="Key columns identify a row for upserts">Key</th>
                        <th><span class="sr-only">Remove</span></th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                    <template x-for="(row, i) in rows" :key="i">
                        <tr>
                            <td class="!px-2">
                                <div class="flex flex-col">
                                    <button type="button" class="text-slate-400 hover:text-slate-700" @click="move(i, -1)" aria-label="Move up"><x-icon name="up"/></button>
                                    <button type="button" class="text-slate-400 hover:text-slate-700" @click="move(i, 1)" aria-label="Move down"><x-icon name="down"/></button>
                                </div>
                            </td>
                            <td class="min-w-56">
                                <input class="input" list="sheet-headers" :name="`columns[${i}][source_column]`" x-model="row.source_column" @change="suggest(row)" placeholder="e.g. product_name" aria-label="Sheet column">
                                <p class="mt-1 truncate text-xs text-slate-400" x-show="samplesFor(row.source_column)" x-text="'e.g. ' + samplesFor(row.source_column)"></p>
                                <p class="mt-1 text-xs text-amber-700" x-show="isMissing(row.source_column)" x-cloak>Not in the current header row</p>
                            </td>
                            <td class="text-slate-400">→</td>
                            <td class="min-w-48"><input class="input font-mono" :name="`columns[${i}][target_column]`" x-model="row.target_column" placeholder="auto" pattern="[a-z][a-z0-9_]*" aria-label="Database column"></td>
                            <td>
                                <select class="input min-w-52" :name="`columns[${i}][data_type]`" x-model="row.data_type" aria-label="Type">
                                    @foreach ($types as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            </td>
                            <td><input class="input w-32 font-mono" :name="`columns[${i}][date_format]`" x-model="row.date_format" :disabled="!['date','datetime'].includes(row.data_type)" placeholder="d.m.Y" aria-label="Date format"></td>
                            <td class="text-center">
                                <input type="hidden" :name="`columns[${i}][is_key]`" :value="row.is_key ? 1 : 0">
                                <input type="checkbox" class="checkbox mt-2.5" x-model="row.is_key" aria-label="Key column">
                            </td>
                            <td><button type="button" class="btn-ghost btn-sm mt-0.5" @click="removeRow(i)" aria-label="Remove column"><x-icon name="trash" class="size-3.5"/></button></td>
                        </tr>
                    </template>
                    </tbody>
                </table>
            </div>
            <p class="border-t border-slate-100 px-6 py-3.5 text-xs text-slate-500">
                <span x-show="mode === 'upsert' && keyCount === 0" class="font-medium text-amber-700">Mark at least one key column (e.g. date + product) for upsert mode. </span>
                Date format uses PHP notation (<code class="code">d.m.Y</code>, <code class="code">m/d/Y</code>); leave empty to auto-detect.
                System columns <code class="code">_mapping_id</code>, <code class="code">_row_key</code>, <code class="code">_sheet_row</code>, <code class="code">_synced_at</code> are added to every table.
            </p>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                @if ($mapping->exists)
                    <button type="button" class="btn-danger" @click="$dispatch('confirm-delete')"><x-icon name="trash"/> Delete mapping</button>
                @endif
            </div>
            <div class="flex gap-2">
                <a href="{{ route('spreadsheets.show', $tab->spreadsheet) }}" class="btn-secondary">Cancel</a>
                <button class="btn-primary">Save mapping</button>
            </div>
        </div>
    </form>

    @if ($mapping->exists)
        <div x-data="{ open: false }" @confirm-delete.window="open = true" x-show="open" x-cloak
             class="fixed inset-0 z-40 grid place-items-center bg-slate-900/40 p-4" role="dialog" aria-modal="true" aria-labelledby="delete-title" @keydown.escape.window="open = false">
            <form method="POST" action="{{ route('mappings.destroy', $mapping) }}" class="card card-body w-full max-w-md space-y-4" @click.outside="open = false">
                @csrf @method('DELETE')
                <h2 id="delete-title" class="text-lg font-semibold text-slate-900">Delete this mapping?</h2>
                <p class="text-sm text-slate-600">The tab will no longer be written to <code class="code">{{ $mapping->target_table }}</code>.</p>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="purge" value="1" class="checkbox"> Also delete the rows it already wrote</label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn-secondary" @click="open = false">Cancel</button>
                    <button class="btn-danger bg-red-600 text-white hover:bg-red-700">Delete mapping</button>
                </div>
            </form>
        </div>
    @endif
</x-layouts.app>
