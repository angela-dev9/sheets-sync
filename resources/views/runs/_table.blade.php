<div class="overflow-x-auto">
    <table class="data-table">
        <thead><tr><th>#</th><th>Spreadsheet</th><th>Trigger</th><th>Status</th><th class="text-right">Rows read</th><th class="text-right">Rows written</th><th>Started</th><th>Duration</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
        @forelse ($runs as $run)
            <tr>
                <td><a class="font-mono text-xs font-semibold text-brand-600 hover:underline" href="{{ route('runs.show', $run) }}">#{{ $run->id }}</a></td>
                <td>@if ($run->spreadsheet)<a class="font-medium text-slate-900 hover:text-brand-600" href="{{ route('spreadsheets.show', $run->spreadsheet) }}">{{ $run->spreadsheet->name }}</a>@else<span class="text-slate-400">deleted</span>@endif</td>
                <td><span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">{{ $run->triggered_by }}</span></td>
                <td><x-status-badge :status="$run->status"/></td>
                <td class="text-right tabular-nums">{{ number_format($run->rows_read) }}</td>
                <td class="text-right font-medium tabular-nums text-slate-900">{{ number_format($run->rows_written) }}</td>
                <td class="whitespace-nowrap text-slate-500" title="{{ $run->created_at }}">{{ $run->created_at->diffForHumans() }}</td>
                <td class="text-slate-500 tabular-nums">{{ $run->duration() ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="py-12 text-center text-slate-500">No syncs yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
