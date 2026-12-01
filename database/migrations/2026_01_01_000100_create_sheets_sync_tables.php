<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A Google Spreadsheet (file) that should be synced.
        Schema::create('spreadsheets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('google_id', 128)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_status', 20)->nullable();
            $table->timestamps();
        });

        // A tab (worksheet) inside a spreadsheet that should be extracted.
        Schema::create('sheet_tabs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spreadsheet_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('header_row')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['spreadsheet_id', 'name']);
        });

        // "Data of this tab goes to this database table" - a tab can feed many tables.
        Schema::create('table_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_tab_id')->constrained()->cascadeOnDelete();
            $table->string('target_table', 64);
            $table->string('sync_mode', 10)->default('upsert'); // upsert | replace | append
            $table->boolean('prune_missing')->default(false);   // upsert only: delete rows no longer in the sheet
            $table->boolean('skip_empty_rows')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('target_table');
            $table->unique(['sheet_tab_id', 'target_table']); // one mapping per tab+table keeps mapping ids (and row keys) stable
        });

        // Sheet column (by header name) -> database column.
        Schema::create('column_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('table_mapping_id')->constrained()->cascadeOnDelete();
            $table->string('source_column');
            $table->string('target_column', 64);
            $table->string('data_type', 20)->default('string');
            $table->string('date_format', 50)->nullable();
            $table->boolean('is_key')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['table_mapping_id', 'target_column']);
        });

        // History of every sync execution (one row per spreadsheet per run).
        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spreadsheet_id')->nullable()->constrained()->nullOnDelete();
            $table->string('triggered_by', 20);         // schedule | manual | cli
            $table->string('status', 20)->default('queued'); // queued | running | success | partial | failed
            $table->unsignedInteger('rows_read')->default(0);
            $table->unsignedInteger('rows_written')->default(0);
            $table->json('details')->nullable();         // per-mapping results
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('column_mappings');
        Schema::dropIfExists('table_mappings');
        Schema::dropIfExists('sheet_tabs');
        Schema::dropIfExists('spreadsheets');
    }
};
