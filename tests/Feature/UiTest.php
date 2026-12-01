<?php

namespace Tests\Feature;

use App\Enums\SyncStatus;
use App\Models\Spreadsheet;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Sheets\Readers\ArrayReader;
use App\Services\Sheets\Readers\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(SpreadsheetReader::class, (new ArrayReader)->setTab('1Sheet_ID-x', 'Orders', [
            ['Date', 'Product Name', 'Price', 'Amount'],
            ['2026-11-01', 'Mouse', 10, 2],
        ], 'Orders 2026'));
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('orders');
        parent::tearDown();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Log in');
    }

    public function test_login(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'secret'])->assertRedirect('/');
    }

    public function test_full_flow_add_spreadsheet_map_tab_and_sync(): void
    {
        $this->actingAs(User::factory()->create());

        // Add by URL: id is extracted, title and first tab come from the sheet.
        $this->post('/spreadsheets', ['google_id' => 'https://docs.google.com/spreadsheets/d/1Sheet_ID-x/edit#gid=0'])
            ->assertRedirect();
        $spreadsheet = Spreadsheet::firstOrFail();
        $this->assertSame('Orders 2026', $spreadsheet->name);
        $tab = $spreadsheet->tabs()->firstOrFail();

        $this->getJson("/tabs/{$tab->id}/preview")->assertOk()
            ->assertJsonPath('headers.1.name', 'Product Name')
            ->assertJsonPath('headers.1.suggested', 'product_name')
            ->assertJsonPath('total_rows', 1);

        $this->post("/tabs/{$tab->id}/mappings", [
            'target_table' => 'orders', 'sync_mode' => 'upsert', 'skip_empty_rows' => 1, 'is_active' => 1,
            'columns' => [
                ['source_column' => 'Date', 'target_column' => 'date', 'data_type' => 'date', 'is_key' => 1],
                ['source_column' => 'Product Name', 'target_column' => '', 'data_type' => 'string', 'is_key' => 1],
                ['source_column' => 'Price', 'target_column' => 'product_price', 'data_type' => 'decimal', 'is_key' => 0],
                ['source_column' => '', 'target_column' => '', 'data_type' => 'string', 'is_key' => 0], // blank row ignored
            ],
        ])->assertRedirect("/spreadsheets/{$spreadsheet->id}")->assertSessionHasNoErrors();

        $this->get("/spreadsheets/{$spreadsheet->id}")->assertOk()->assertSee('product_name')->assertSee('orders');

        // QUEUE_CONNECTION=sync in tests: the job runs immediately.
        $this->post("/spreadsheets/{$spreadsheet->id}/sync")->assertRedirect();
        $run = SyncRun::latest('id')->first();
        $this->assertSame(SyncStatus::Success, $run->status, (string) $run->message);
        $this->assertSame('Mouse', DB::table('orders')->value('product_name'));

        foreach (['/', '/spreadsheets', "/runs/{$run->id}", '/runs', '/data', '/data/orders', '/settings', "/tabs/{$tab->id}/mappings/create"] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/data/users')->assertNotFound();
    }

    public function test_mapping_validation_errors_are_shown(): void
    {
        $this->actingAs(User::factory()->create());
        $tab = Spreadsheet::create(['name' => 'x', 'google_id' => '1Sheet_ID-x'])->tabs()->create(['name' => 'Orders']);

        $this->post("/tabs/{$tab->id}/mappings", ['target_table' => 'users', 'sync_mode' => 'upsert', 'columns' => [['source_column' => 'Date']]])
            ->assertSessionHasErrors(['target_table', 'columns']);
    }

    public function test_credentials_upload_validates_the_key(): void
    {
        $this->actingAs(User::factory()->create());
        config(['sheets.credentials_path' => storage_path('framework/testing/sa.json')]);

        $this->post('/settings/credentials', ['credentials' => UploadedFile::fake()->createWithContent('k.json', '{"type":"authorized_user"}')])
            ->assertSessionHasErrors('credentials');

        $key = ['type' => 'service_account', 'project_id' => 'p', 'private_key_id' => 'abc', 'private_key' => '-----BEGIN PRIVATE KEY-----', 'client_email' => 'sync@p.iam.gserviceaccount.com'];
        $this->post('/settings/credentials', ['credentials' => UploadedFile::fake()->createWithContent('k.json', json_encode($key))])
            ->assertSessionHasNoErrors();
        $this->get('/settings')->assertSee('sync@p.iam.gserviceaccount.com');
        @unlink(storage_path('framework/testing/sa.json'));
    }

    public function test_config_export_download(): void
    {
        $this->actingAs(User::factory()->create());
        $this->artisan('sheets:config:import', ['file' => 'sheets-config.example.json']);

        $response = $this->get('/settings/config/export')->assertOk();
        $this->assertStringContainsString('"product_price"', $response->streamedContent());
    }
}
