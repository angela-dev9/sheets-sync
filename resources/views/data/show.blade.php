<x-layouts.app :title="$table" :back="route('data.index')" back-label="Data">
    <x-slot:heading><span class="font-mono">{{ $table }}</span></x-slot:heading>
    <x-slot:subtitle>{{ number_format($rows->total()) }} rows{{ request('mapping') ? ' from mapping #'.request('mapping') : '' }} · {{ count($columns) }} columns</x-slot:subtitle>
    <x-slot:actions>
        <form method="GET" class="flex gap-2">
            @if (request('mapping'))<input type="hidden" name="mapping" value="{{ request('mapping') }}">@endif
            <label for="q" class="sr-only">Search</label>
            <div class="relative">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400"/>
                <input id="q" name="q" value="{{ request('q') }}" class="input w-64 pl-10" placeholder="Search text columns…">
            </div>
            <button class="btn-secondary">Search</button>
        </form>
    </x-slot:actions>

    <div class="card overflow-x-auto">
        <table class="data-table">
            <thead>
            <tr>
                @foreach ($columns as $c)
                    @php($dir = $sort === $c['name'] && $direction === 'asc' ? 'desc' : 'asc')
                    <th @class(['!text-slate-400' => str_starts_with($c['name'], '_')]) title="{{ $c['type'] }}{{ $c['comment'] ? ' · '.$c['comment'] : '' }}">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => $c['name'], 'dir' => $dir]) }}" @class(['hover:text-brand-600', 'text-brand-600' => $sort === $c['name']])>
                            {{ $c['name'] }} @if ($sort === $c['name']){{ $direction === 'asc' ? '↑' : '↓' }}@endif
                        </a>
                        <span class="block font-mono text-[10px] font-normal tracking-normal normal-case text-slate-400">{{ $c['type'] }}</span>
                    </th>
                @endforeach
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $c)
                        @php($v = $row->{$c['name']})
                        <td @class(['whitespace-nowrap', 'font-mono text-xs text-slate-400' => str_starts_with($c['name'], '_')])>
                            @if ($v === null)<span class="text-slate-300">null</span>@elseif ($c['name'] === '_row_key')<span title="{{ $v }}">{{ substr($v, 0, 10) }}…</span>@else{{ \Illuminate\Support\Str::limit((string) $v, 60) }}@endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="py-12 text-center text-slate-500">No rows.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.app>
