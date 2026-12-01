<x-layouts.app title="Data" subtitle="Database tables written by the sync (read-only browser).">
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($tables as $t)
            <a href="{{ route('data.show', $t['name']) }}" class="card card-body group block transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-lg hover:shadow-brand-900/5">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 place-items-center rounded-2xl bg-brand-50 text-brand-600 transition group-hover:bg-brand-600 group-hover:text-white"><x-icon name="database" class="size-5"/></span>
                        <div>
                            <h2 class="font-mono font-semibold text-slate-900">{{ $t['name'] }}</h2>
                            <p class="text-xs text-slate-500">{{ $t['columns'] }} columns · last write {{ $t['last_synced_at'] ? \Carbon\Carbon::parse($t['last_synced_at'])->diffForHumans() : 'never' }}</p>
                        </div>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold whitespace-nowrap tabular-nums text-slate-700">{{ number_format($t['rows']) }} rows</span>
                </div>
                @if (count($t['mappings']))
                    <ul class="mt-4 space-y-1.5 border-t border-slate-100 pt-4 text-xs text-slate-600">
                        @foreach ($t['mappings'] as $m)
                            <li class="flex items-center gap-2"><x-icon name="sheet" class="size-3.5 text-slate-400"/> {{ $m->tab->spreadsheet->name }} / {{ $m->tab->name }} <span class="text-slate-400">({{ $m->sync_mode->value }})</span></li>
                        @endforeach
                    </ul>
                @endif
            </a>
        @empty
            <div class="card card-body col-span-full py-16 text-center">
                <span class="mx-auto grid size-14 place-items-center rounded-2xl bg-brand-50 text-brand-600"><x-icon name="database" class="size-7"/></span>
                <p class="mt-4 text-sm text-slate-500">No tables yet. They are created by the first sync.</p>
            </div>
        @endforelse
    </div>
</x-layouts.app>
