<x-layouts.app title="Settings" subtitle="Google API credentials, connection test and the configuration file.">

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <div class="card-header"><h2 class="flex items-center gap-3 font-semibold text-slate-900"><span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600"><x-icon name="shield"/></span> Google service account</h2></div>
            <div class="card-body space-y-5">
                @if ($demoMode)
                    <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Demo mode is on (<code class="code">SHEETS_READER=demo</code>): sample data is read from <code class="code">database/demo/sheets.json</code> instead of Google. Set <code class="code">SHEETS_READER=google</code> in <code class="code">.env</code> to use real spreadsheets.</p>
                @endif
                @if ($credentials)
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-slate-500">Service account</dt><dd class="font-mono break-all text-slate-900 select-all">{{ $credentials['client_email'] }}</dd>
                        <dt class="text-slate-500">Project</dt><dd class="font-mono">{{ $credentials['project_id'] }}</dd>
                        <dt class="text-slate-500">Key id</dt><dd class="font-mono">{{ $credentials['private_key_id'] }}</dd>
                        <dt class="text-slate-500">Stored at</dt><dd class="font-mono text-xs break-all text-slate-500">{{ $credentialsPath }}</dd>
                    </dl>
                    <p class="text-sm text-slate-600">Share each spreadsheet with the service-account e-mail above (Share → Viewer).</p>
                @elseif ($credentialsError)
                    <p class="text-sm text-red-700">{{ $credentialsError }}</p>
                @else
                    <p class="text-sm text-slate-600">No key uploaded yet. Follow <span class="font-medium">docs/GOOGLE_API_SETUP.md</span> to create a service account and download its JSON key.</p>
                @endif

                <form method="POST" action="{{ route('settings.credentials') }}" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 pt-6">
                    @csrf
                    <label for="credentials" class="label">{{ $credentials ? 'Replace' : 'Upload' }} JSON key</label>
                    <input id="credentials" name="credentials" type="file" accept="application/json,.json" required class="block w-full text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-xl file:border-0 file:bg-brand-50 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                    @error('credentials')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn-primary"><x-icon name="upload"/> Save key</button>
                </form>

                <form method="POST" action="{{ route('settings.test') }}" class="space-y-3 border-t border-slate-100 pt-6">
                    @csrf
                    <label for="spreadsheet" class="label">Test access to a spreadsheet</label>
                    <div class="flex gap-2">
                        <input id="spreadsheet" name="spreadsheet" value="{{ old('spreadsheet') }}" required class="input font-mono" placeholder="Spreadsheet URL or ID">
                        <button class="btn-secondary shrink-0">Test</button>
                    </div>
                </form>
            </div>
        </section>

        <div class="space-y-6">
            <section class="card">
                <div class="card-header"><h2 class="flex items-center gap-3 font-semibold text-slate-900"><span class="grid size-9 place-items-center rounded-xl bg-sky-50 text-sky-600"><x-icon name="file-json"/></span> Configuration file</h2></div>
                <div class="card-body space-y-5">
                    <p class="text-sm text-slate-600">The whole configuration (files, tabs, column mappings) can be kept in a JSON file, versioned in git, and applied with <code class="code">php artisan sheets:config:import</code> or here.</p>
                    <a href="{{ route('settings.export') }}" class="btn-secondary"><x-icon name="download"/> Download current config</a>
                    <form method="POST" action="{{ route('settings.import') }}" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 pt-6">
                        @csrf
                        <label for="config" class="label">Import config (JSON)</label>
                        <input id="config" name="config" type="file" accept="application/json,.json" required class="block w-full text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-xl file:border-0 file:bg-brand-50 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100">
                        @error('config')<p class="error">{{ $message }}</p>@enderror
                        <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="prune" value="1" class="checkbox"> Remove spreadsheets that are not in the file</label>
                        <button class="btn-primary"><x-icon name="upload"/> Import</button>
                    </form>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="flex items-center gap-3 font-semibold text-slate-900"><span class="grid size-9 place-items-center rounded-xl bg-violet-50 text-violet-600"><x-icon name="clock"/></span> Schedule</h2></div>
                <div class="card-body text-sm text-slate-600 space-y-2">
                    <p>Daily sync at <span class="font-medium text-slate-900">{{ config('sheets.schedule_time') }}</span> ({{ config('sheets.schedule_timezone') }}) — {{ config('sheets.schedule_enabled') ? 'enabled' : 'disabled' }}.</p>
                    <p>Change it with <code class="code">SHEETS_SYNC_TIME</code>, <code class="code">SHEETS_SYNC_TIMEZONE</code> and <code class="code">SHEETS_SYNC_ENABLED</code> in <code class="code">.env</code>. Cron must call <code class="code">php artisan schedule:run</code> every minute (the setup script installs it).</p>
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
