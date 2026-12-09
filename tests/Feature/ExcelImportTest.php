<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\ImportLog;
use App\Models\Permission;
use App\Models\PicAlias;
use App\Models\Role;
use App\Models\User;
use App\Services\DataFilterService;
use App\Services\PicNameNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * R5-01/02/07: alur import aset setelah controller dipecah ke
 * request/service/response + policy kepemilikan batch.
 */
class ExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->admin = $this->makeUser('Admin Import', 'admin');
    }

    private function makeUser(string $nama, string $roleName = 'user'): User
    {
        static $sequence = 0;
        $sequence++;

        $role = Role::firstOrCreate(
            ['name' => $roleName],
            ['display_name' => ucfirst($roleName), 'description' => 'test']
        );

        $permissions = $roleName === 'admin'
            ? ['manage_fixed_assets', 'view_dashboard']
            : ['view_dashboard'];

        $role->permissions()->syncWithoutDetaching(
            collect($permissions)->map(fn (string $name) => Permission::firstOrCreate(
                ['name' => $name],
                ['display_name' => $name, 'description' => 'test']
            ))->pluck('id')->all()
        );

        return User::create([
            'name' => $nama,
            'nama_lengkap' => $nama,
            'nip' => 'NIPIMP'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT),
            'username' => 'imp'.$sequence,
            'email' => 'imp'.$sequence.'@example.test',
            'password' => 'rahasia123',
            'role_id' => $role->id,
        ]);
    }

    /**
     * Buat batch beserta file CSV nyata agar `detectHeaders()` bisa membaca.
     */
    private function makeBatch(?User $owner = null, array $attributes = []): ImportBatch
    {
        $owner ??= $this->admin;

        $stored = 'imports/'.str()->uuid().'.csv';
        Storage::put($stored, "kode,nama_fixed_asset,pic\nAST-001,Monitor Pasien,Ns. Ani\n");

        return ImportBatch::create(array_merge([
            'user_id' => $owner->id,
            'entity_type' => 'fixed_assets',
            'original_filename' => 'aset.csv',
            'stored_filename' => $stored,
            'status' => 'pending',
            'total_rows' => 0,
        ], $attributes));
    }

    public function test_index_hanya_menampilkan_batch_milik_sendiri(): void
    {
        $this->makeBatch(null, ['original_filename' => 'punya-saya.csv']);

        $userLain = $this->makeUser('User Lain');
        $this->makeBatch($userLain, ['original_filename' => 'punya-orang-lain.csv']);

        $response = $this->actingAs($this->admin)->get('/imports');

        $response->assertOk();
        $response->assertSee('punya-saya.csv');
        $response->assertDontSee('punya-orang-lain.csv');
    }

    public function test_halaman_upload_dapat_dirender(): void
    {
        $this->actingAs($this->admin)->get('/imports/create')
            ->assertOk()
            ->assertSee('Upload');
    }

    public function test_download_template_mengembalikan_excel_dengan_header_sesuai_config(): void
    {
        $response = $this->actingAs($this->admin)->get('/imports/template');

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );
        $this->assertStringContainsString(
            'attachment',
            (string) $response->headers->get('content-disposition')
        );

        $path = $response->baseResponse->getFile()->getPathname();

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        $headers = [];

        foreach ($sheet->getRowIterator(1, 1)->current()->getCellIterator() as $cell) {
            $value = $cell->getValue();
            if ($value !== null && $value !== '') {
                $headers[] = $value;
            }
        }

        // Struktur template = daftar field di config (satu sumber kebenaran).
        $this->assertSame(array_values(config('imports.fields')), $headers);
        $this->assertArrayHasKey('pic', config('imports.fields'));
    }

    public function test_header_template_terdeteksi_otomatis_saat_diunggah_ulang(): void
    {
        $response = $this->actingAs($this->admin)->get('/imports/template');
        $path = $response->baseResponse->getFile()->getPathname();

        $stored = 'imports/'.str()->uuid().'.xlsx';
        Storage::put($stored, file_get_contents($path));

        $batch = ImportBatch::create([
            'user_id' => $this->admin->id,
            'entity_type' => 'fixed_assets',
            'original_filename' => 'template-import-aset.xlsx',
            'stored_filename' => $stored,
            'status' => 'pending',
            'total_rows' => 0,
        ]);

        $headers = app(\App\Services\ExcelImportService::class)->detectHeaders($batch);

        $this->assertCount(count(config('imports.fields')), $headers);

        foreach ($headers as $header) {
            $this->assertNotNull(
                $header['suggested_field'],
                'Header template tidak terdeteksi otomatis: '.$header['excel_header']
            );
        }
    }

    public function test_mapping_menampilkan_header_dan_field_tersedia(): void
    {
        $batch = $this->makeBatch();

        $response = $this->actingAs($this->admin)->get('/imports/'.$batch->id.'/mapping');

        $response->assertOk();
        $response->assertSee('kode');
        $response->assertSee('Nama Fixed Asset');
    }

    public function test_batch_milik_user_lain_tidak_bisa_diakses(): void
    {
        $batch = $this->makeBatch($this->makeUser('Pemilik Lain'));

        $this->actingAs($this->admin)->get('/imports/'.$batch->id.'/mapping')->assertForbidden();
        $this->actingAs($this->admin)->get('/imports/'.$batch->id)->assertForbidden();
        $this->actingAs($this->admin)->get('/imports/'.$batch->id.'/progress')->assertForbidden();
        $this->actingAs($this->admin)->delete('/imports/'.$batch->id)->assertForbidden();
    }

    public function test_konfigurasi_mapping_tersimpan_dan_mengarah_ke_preview(): void
    {
        $batch = $this->makeBatch();

        $response = $this->actingAs($this->admin)->post('/imports/'.$batch->id.'/configure-mapping', [
            'mapping' => [
                'kode' => 'kode',
                'nama_fixed_asset' => 'nama_fixed_asset',
                'pic' => 'pic',
            ],
        ]);

        $response->assertRedirect(route('imports.preview', $batch->id));
        $response->assertSessionHas('success');

        $batch->refresh();

        $this->assertSame('mapping', $batch->status);
        $this->assertSame('nama_fixed_asset', $batch->mapping_config['nama_fixed_asset']);
    }

    public function test_preview_membaca_file_dan_menyimpan_log_validasi(): void
    {
        // mapping_config di-key oleh huruf kolom Excel (A, B, C, ...),
        // sesuai yang dikirim form mapping.
        $batch = $this->makeBatch(null, [
            'status' => 'mapping',
            'mapping_config' => [
                'A' => 'kode',
                'B' => 'nama_fixed_asset',
                'C' => 'pic',
            ],
        ]);

        $response = $this->actingAs($this->admin)->get('/imports/'.$batch->id.'/preview');

        $response->assertOk();

        $this->assertSame(1, ImportLog::where('import_batch_id', $batch->id)->count());

        $batch->refresh();
        $this->assertSame(1, $batch->total_rows);
    }

    public function test_show_menampilkan_log_dan_bisa_difilter(): void
    {
        $batch = $this->makeBatch();

        ImportLog::create([
            'import_batch_id' => $batch->id,
            'row_index' => 2,
            'row_data' => ['kode' => 'AST-001'],
            'mapped_data' => ['kode' => 'AST-001', 'nama_fixed_asset' => 'Monitor Pasien'],
            'status' => 'valid',
        ]);

        ImportLog::create([
            'import_batch_id' => $batch->id,
            'row_index' => 3,
            'row_data' => ['kode' => ''],
            'mapped_data' => ['kode' => ''],
            'status' => 'error',
            'errors' => ['kode' => ['Kode wajib diisi']],
        ]);

        $all = $this->actingAs($this->admin)->get('/imports/'.$batch->id);
        $all->assertOk();
        $this->assertSame(2, $all->viewData('logs')->total());

        $onlyErrors = $this->actingAs($this->admin)->get('/imports/'.$batch->id.'?status=error');
        $onlyErrors->assertOk();
        $this->assertSame(1, $onlyErrors->viewData('logs')->total());

        $search = $this->actingAs($this->admin)->get('/imports/'.$batch->id.'?search=Monitor');
        $search->assertOk();
        $this->assertSame(1, $search->viewData('logs')->total());

        // Sort kolom di luar whitelist tidak boleh menyebabkan error SQL.
        $unsafe = $this->actingAs($this->admin)->get('/imports/'.$batch->id.'?sort_by=id;DROP%20TABLE&sort_order=desc');
        $unsafe->assertOk();
    }

    public function test_progress_data_mengembalikan_json(): void
    {
        $batch = $this->makeBatch(null, ['total_rows' => 10, 'processed_rows' => 4, 'status' => 'processing']);

        $response = $this->actingAs($this->admin)->getJson('/imports/'.$batch->id.'/progress-data');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.batch_id', $batch->id);
        $response->assertJsonPath('data.total_rows', 10);
        $response->assertJsonPath('data.processed_rows', 4);
    }

    public function test_download_filtered_mengembalikan_file_excel(): void
    {
        $batch = $this->makeBatch();

        ImportLog::create([
            'import_batch_id' => $batch->id,
            'row_index' => 2,
            'row_data' => ['kode' => 'AST-001'],
            'mapped_data' => ['kode' => 'AST-001'],
            'status' => 'error',
            'errors' => ['kode' => ['Kode wajib diisi']],
        ]);

        $response = $this->actingAs($this->admin)
            ->get('/imports/'.$batch->id.'/download-filtered?type=errors');

        $response->assertOk();
        $this->assertStringContainsString(
            'attachment',
            (string) $response->headers->get('content-disposition')
        );
    }

    public function test_cancel_mengubah_status_dan_retry_hanya_untuk_batch_gagal(): void
    {
        $batch = $this->makeBatch();

        $cancel = $this->actingAs($this->admin)->post('/imports/'.$batch->id.'/cancel');
        $cancel->assertRedirect();
        $cancel->assertSessionHas('success');
        $this->assertSame('cancelled', $batch->fresh()->status);

        // Batch yang belum gagal tidak boleh di-retry.
        $retry = $this->actingAs($this->admin)->post('/imports/'.$batch->id.'/retry');
        $retry->assertRedirect();
        $retry->assertSessionHasErrors('error');

        $batch->update(['status' => 'failed']);

        $retryFailed = $this->actingAs($this->admin)->post('/imports/'.$batch->id.'/retry');
        $retryFailed->assertRedirect(route('imports.mapping', $batch->id));
        $this->assertSame('pending', $batch->fresh()->status);
    }

    public function test_destroy_menghapus_batch_dan_file(): void
    {
        $batch = $this->makeBatch();
        $stored = $batch->stored_filename;

        Storage::assertExists($stored);

        $response = $this->actingAs($this->admin)->delete('/imports/'.$batch->id);

        $response->assertRedirect(route('imports.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('import_batches', ['id' => $batch->id]);
        Storage::assertMissing($stored);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/imports')->assertRedirect('/login');
    }

    public function test_import_mengabaikan_kolom_pic_dan_tidak_mengubah_pic_aset(): void
    {
        $pic = $this->makeUser('Ns. Ani');

        PicAlias::create([
            'alias' => 'Ns. Ani',
            'normalized_alias' => app(PicNameNormalizer::class)->normalize('Ns. Ani'),
            'user_id' => $pic->id,
            'status' => PicAlias::STATUS_MAPPED,
            'confidence' => 1.0,
        ]);

        $filter = app(DataFilterService::class);

        // Teks PIC tidak lagi di-resolve menjadi user, bahkan saat alias sudah mapped.
        $resolved = $filter->resolveForeignKeys(['pic' => 'Ns. Ani', 'nama_fixed_asset' => 'Monitor']);
        $this->assertArrayNotHasKey('pic_user_id', $resolved);

        // PIC juga tidak boleh ikut tersimpan lewat import.
        $this->assertArrayNotHasKey('pic_user_id', config('imports.fields'));
        $this->assertContains('pic', config('imports.ignored_fields'));
        $this->assertContains('pic_user_id', config('imports.ignored_fields'));
    }
}
