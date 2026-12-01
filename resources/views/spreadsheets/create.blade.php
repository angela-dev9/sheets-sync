<x-layouts.app title="Add spreadsheet" subtitle="Connect a Google Sheets file. Its title and first tab are read from Google." :back="route('spreadsheets.index')" back-label="Spreadsheets" :hide-error-summary="true">
    <div class="mx-auto max-w-2xl">
        @if ($serviceAccount)
            <div class="flex items-start gap-3 rounded-2xl border border-brand-100 bg-brand-50 px-4 py-3.5 text-sm text-brand-900">
                <x-icon name="shield" class="mt-px size-5 text-brand-500"/>
                <div>
                    First share the spreadsheet (Viewer) with the service account:
                    <code class="code mt-1 inline-block bg-white select-all">{{ $serviceAccount }}</code>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('spreadsheets.store') }}" class="card mt-6">
            @csrf
            <div class="card-header">
                <div>
                    <h2 class="font-semibold text-slate-900">Spreadsheet details</h2>
                    <p class="text-xs text-slate-500">Paste the browser URL; the ID is extracted automatically.</p>
                </div>
            </div>
            <div class="card-body space-y-5">
                <div>
                    <label for="google_id" class="label">Spreadsheet URL or ID</label>
                    <input id="google_id" name="google_id" value="{{ old('google_id') }}" required class="input font-mono" placeholder="https://docs.google.com/spreadsheets/d/1AbC…/edit">
                    @error('google_id')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="name" class="label">Display name <span class="font-normal text-slate-400">(optional)</span></label>
                    <input id="name" name="name" value="{{ old('name') }}" class="input" placeholder="Defaults to the spreadsheet title">
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-100 px-6 py-4">
                <a href="{{ route('spreadsheets.index') }}" class="btn-secondary">Cancel</a>
                <button class="btn-primary"><x-icon name="plus"/> Add spreadsheet</button>
            </div>
        </form>
    </div>
</x-layouts.app>
