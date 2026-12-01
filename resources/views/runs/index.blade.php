<x-layouts.app title="Sync history" subtitle="Every automatic (daily) and manual sync, with per-table results.">
    @if ($hasPending)
        @push('head')<meta http-equiv="refresh" content="4">@endpush
    @endif
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap gap-2">
            <label class="sr-only" for="f-s">Spreadsheet</label>
            <select id="f-s" name="spreadsheet" class="input w-auto bg-white" onchange="this.form.submit()">
                <option value="">All spreadsheets</option>
                @foreach ($spreadsheets as $id => $name)<option value="{{ $id }}" @selected(request('spreadsheet') == $id)>{{ $name }}</option>@endforeach
            </select>
            <label class="sr-only" for="f-st">Status</label>
            <select id="f-st" name="status" class="input w-auto bg-white" onchange="this.form.submit()">
                <option value="">Any status</option>
                @foreach (\App\Enums\SyncStatus::cases() as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
        </form>
    </x-slot:actions>

    <div class="card overflow-hidden">
        @include('runs._table', ['runs' => $runs])
    </div>
    <div class="mt-4">{{ $runs->links() }}</div>
</x-layouts.app>
