<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\LogAktivitas;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveDokumenService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Storage::fake('local');

    $this->documentStorage = Mockery::mock(
        GoogleDriveDokumenService::class
    );

    $this->app->instance(
        GoogleDriveDokumenService::class,
        $this->documentStorage
    );
});

function buatKategoriUpload(array $attributes = []): KategoriDokumen
{
    return KategoriDokumen::create(array_merge([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Laporan Hasil Audit',
        'status' => 'aktif',
    ], $attributes));
}

function dataUploadDokumen(
    KategoriDokumen $kategori,
    array $attributes = []
): array {
    return array_merge([
        'nomor_dokumen' => 'DOK/SPI/2026/UPLOAD-001',
        'judul' => 'Laporan Audit Unit Pelayanan',
        'kategori_id' => $kategori->id,
        'tahun' => 2026,
        'tanggal_dokumen' => '2026-11-13',
        'deskripsi' => 'Ringkasan pemeriksaan unit pelayanan.',
        'file' => UploadedFile::fake()->create(
            'laporan.pdf',
            250,
            'application/pdf'
        ),
    ], $attributes);
}

function metadataGoogleDriveUpload(): array
{
    return [
        'storage_provider' => Dokumen::STORAGE_GOOGLE_DRIVE,
        'google_drive_file_id' => 'test-google-drive-file-id',
        'path_file' => null,
        'mime_type' => 'application/pdf',
        'checksum_sha256' => hash('sha256', 'test-document'),
        'ukuran_kb' => 250,
    ];
}

test('administrators can view the document upload form', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    buatKategoriUpload();

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->get(route('dokumen.create'))
        ->assertOk()
        ->assertSee('Unggah Dokumen')
        ->assertSee('Metadata &amp; Identitas', false)
        ->assertSee('Berkas Lampiran')
        ->assertSee('Simpan Dokumen')
        ->assertDontSee('Tingkat Kerahasiaan Berkas');
});

test('administrators can upload a supported document to google drive', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $category = buatKategoriUpload();

    $metadata = metadataGoogleDriveUpload();

    $this->documentStorage
        ->shouldReceive('upload')
        ->once()
        ->withArgs(function ($kategori, $file, $name) use ($category) {
            return $kategori instanceof KategoriDokumen
                && $kategori->id === $category->id
                && $file instanceof UploadedFile
                && $name === 'laporan.pdf';
        })
        ->andReturn($metadata);

    actingAs($admin)
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($category)
        )
        ->assertRedirect(route('dokumen.index'))
        ->assertSessionHas('success');

    $dokumen = Dokumen::where(
        'nomor_dokumen',
        'DOK/SPI/2026/UPLOAD-001'
    )->firstOrFail();

    expect($dokumen->uploader_id)->toBe($admin->id)
        ->and($dokumen->kategori_id)->toBe($category->id)
        ->and($dokumen->status)->toBe('aktif')
        ->and($dokumen->tingkat_kerahasiaan)->toBe('terbatas')
        ->and($dokumen->nama_file)->toBe('laporan.pdf')
        ->and($dokumen->storage_provider)->toBe(
            Dokumen::STORAGE_GOOGLE_DRIVE
        )
        ->and($dokumen->google_drive_file_id)->toBe(
            $metadata['google_drive_file_id']
        )
        ->and($dokumen->path_file)->toBeNull()
        ->and($dokumen->mime_type)->toBe('application/pdf')
        ->and($dokumen->checksum_sha256)->toBe(
            $metadata['checksum_sha256']
        )
        ->and($dokumen->ukuran_kb)->toBe(250)
        ->and($dokumen->isGoogleDriveStorage())->toBeTrue()
        ->and($dokumen->hasStorageReference())->toBeTrue()
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->assertDatabaseHas('log_aktivitas', [
        'user_id' => $admin->id,
        'dokumen_id' => $dokumen->id,
        'aksi' => 'unggah_dokumen',
    ]);
});

test('spi staff can upload documents to google drive', function () {
    $staff = User::factory()->createOne([
        'role' => 'staf_spi',
    ]);

    $category = buatKategoriUpload();

    $this->documentStorage
        ->shouldReceive('upload')
        ->once()
        ->andReturn(metadataGoogleDriveUpload());

    actingAs($staff)
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($category)
        )
        ->assertRedirect(route('dokumen.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('dokumen', [
        'uploader_id' => $staff->id,
        'kategori_id' => $category->id,
        'storage_provider' => Dokumen::STORAGE_GOOGLE_DRIVE,
        'status' => 'aktif',
    ]);
});

test('documents can be uploaded to an active subcategory', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $parent = buatKategoriUpload();

    $child = buatKategoriUpload([
        'parent_id' => $parent->id,
        'kode_kategori' => 'OPS',
        'nama_kategori' => 'Audit Operasional',
    ]);

    $this->documentStorage
        ->shouldReceive('upload')
        ->once()
        ->withArgs(function ($kategori, $file, $name) use ($child) {
            return $kategori->id === $child->id;
        })
        ->andReturn(metadataGoogleDriveUpload());

    actingAs($admin)
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($child)
        )
        ->assertRedirect(route('dokumen.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('dokumen', [
        'kategori_id' => $child->id,
        'storage_provider' => Dokumen::STORAGE_GOOGLE_DRIVE,
    ]);
});

test('main categories with subcategories cannot receive documents', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $parent = buatKategoriUpload();

    buatKategoriUpload([
        'parent_id' => $parent->id,
        'kode_kategori' => 'OPS',
        'nama_kategori' => 'Audit Operasional',
    ]);

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->from(route('dokumen.create'))
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($parent)
        )
        ->assertRedirect(route('dokumen.create'))
        ->assertSessionHasErrors('kategori_id');

    expect(Dokumen::count())->toBe(0);
});

test('inactive categories cannot receive documents', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $category = buatKategoriUpload([
        'status' => 'nonaktif',
    ]);

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->from(route('dokumen.create'))
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($category)
        )
        ->assertRedirect(route('dokumen.create'))
        ->assertSessionHasErrors('kategori_id');

    expect(Dokumen::count())->toBe(0);
});

test('subcategories with inactive parents cannot receive documents', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $parent = buatKategoriUpload([
        'status' => 'nonaktif',
    ]);

    $child = buatKategoriUpload([
        'parent_id' => $parent->id,
        'kode_kategori' => 'OPS',
        'nama_kategori' => 'Audit Operasional',
    ]);

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->from(route('dokumen.create'))
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($child)
        )
        ->assertRedirect(route('dokumen.create'))
        ->assertSessionHasErrors('kategori_id');

    expect(Dokumen::count())->toBe(0);
});

test('upload form only provides categories that can receive documents', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $parent = buatKategoriUpload();

    $child = buatKategoriUpload([
        'parent_id' => $parent->id,
        'kode_kategori' => 'OPS',
        'nama_kategori' => 'Audit Operasional',
    ]);

    $standalone = buatKategoriUpload([
        'kode_kategori' => 'NOTA',
        'nama_kategori' => 'Nota Audit',
    ]);

    buatKategoriUpload([
        'kode_kategori' => 'KKP',
        'nama_kategori' => 'Kertas Kerja Pemeriksaan',
        'status' => 'nonaktif',
    ]);

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->get(route('dokumen.create'))
        ->assertOk()
        ->assertViewHas('kategori', function ($categories) use (
            $child,
            $standalone
        ) {
            return $categories
                ->flatMap(fn ($category) => collect([$category])->concat($category->children))
                ->filter(fn ($category) => $category->canReceiveDocuments())
                ->pluck('id')->sort()->values()->all()
                === collect([
                    $child->id,
                    $standalone->id,
                ])->sort()->values()->all();
        });
});

test('google drive upload failure does not create document metadata', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $category = buatKategoriUpload();

    $this->documentStorage
        ->shouldReceive('upload')
        ->once()
        ->andThrow(new RuntimeException(
            'Google Drive tidak tersedia.'
        ));

    $this->documentStorage
        ->shouldNotReceive('trashUploadedFile');

    actingAs($admin)
        ->from(route('dokumen.create'))
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($category)
        )
        ->assertRedirect(route('dokumen.create'))
        ->assertSessionHasErrors('file');

    expect(Dokumen::count())->toBe(0)
        ->and(LogAktivitas::where(
            'aksi',
            'unggah_dokumen'
        )->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('unsupported document files are rejected without creating a record', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $category = buatKategoriUpload();

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($admin)
        ->from(route('dokumen.create'))
        ->post(
            route('dokumen.store'),
            dataUploadDokumen($category, [
                'nomor_dokumen' => 'DOK/SPI/2026/UPLOAD-002',
                'judul' => 'Berkas Tidak Didukung',
                'file' => UploadedFile::fake()->create(
                    'payload.exe',
                    100,
                    'application/x-msdownload'
                ),
            ])
        )
        ->assertRedirect(route('dokumen.create'))
        ->assertSessionHasErrors('file');

    expect(Dokumen::count())->toBe(0);
});

test('auditees cannot upload documents', function () {
    $user = User::factory()->createOne([
        'role' => 'auditee',
    ]);

    $this->documentStorage->shouldNotReceive('upload');

    actingAs($user)
        ->get(route('dokumen.create'))
        ->assertForbidden();

    actingAs($user)
        ->post(route('dokumen.store'))
        ->assertForbidden();
});
