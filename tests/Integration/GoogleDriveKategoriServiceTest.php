<?php

use App\Models\KategoriDokumen;
use App\Services\GoogleDrive\GoogleDriveKategoriService;
use App\Services\GoogleDrive\GoogleDriveService;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function buatKategoriSinkronisasi(
    array $attributes = []
): KategoriDokumen {
    return KategoriDokumen::create(
        array_merge([
            'kode_kategori' => strtoupper(Str::random(8)),
            'nama_kategori' => 'Kategori Pengujian',
            'status' => 'aktif',
        ], $attributes)
    );
}

function buatFolderSinkronisasi(
    string $id,
    string $name,
    ?string $parentId = null,
    ?string $uuid = null
): DriveFile {
    $properties = [
        'sidokspi_app' => 'SIDOKSPI',
        'sidokspi_type' => $uuid === null
            ? 'root'
            : 'category',
    ];

    if ($uuid !== null) {
        $properties['sidokspi_category_uuid'] = $uuid;
    }

    return new DriveFile([
        'id' => $id,
        'name' => $name,
        'mimeType' => 'application/vnd.google-apps.folder',
        'parents' => $parentId === null
            ? []
            : [$parentId],
        'trashed' => false,
        'appProperties' => $properties,
    ]);
}

function siapkanFolderKategori(
    $drive,
    KategoriDokumen $kategori,
    string $folderId,
    string $parentId = 'root-test'
): DriveFile {
    $folder = buatFolderSinkronisasi(
        $folderId,
        $kategori->getGoogleDriveFolderName(),
        $parentId,
        $kategori->storage_uuid
    );

    $drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturnNull();

    $drive->shouldReceive('createCategoryFolder')
        ->once()
        ->with(
            $kategori->getGoogleDriveFolderName(),
            $kategori->storage_uuid,
            $parentId
        )
        ->andReturn($folder);

    $drive->shouldReceive('assertCategoryFolder')
        ->twice()
        ->with($folderId, $kategori->storage_uuid)
        ->andReturn($folder);

    return $folder;
}

beforeEach(function () {
    $this->drive = Mockery::mock(
        GoogleDriveService::class
    );

    $this->app->instance(
        GoogleDriveService::class,
        $this->drive
    );

    $this->service = $this->app->make(
        GoogleDriveKategoriService::class
    );

    $this->root = buatFolderSinkronisasi(
        'root-test',
        'SIDOKSPI - PDAM Tirta Pinang'
    );

    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:')
        ->and(DB::transactionLevel())->toBe(0)
        ->and(config('cache.default'))->toBe('array');
});

test('unsaved category cannot be synchronized', function () {
    expect(fn() => $this->service->ensureFolder(
        new KategoriDokumen()
    ))->toThrow(
        RuntimeException::class,
        'Kategori harus tersimpan sebelum disinkronkan.'
    );
});

test('dirty category cannot be synchronized', function () {
    $kategori = buatKategoriSinkronisasi();

    $kategori->nama_kategori = 'Nama Belum Tersimpan';

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Kategori harus tersimpan sebelum disinkronkan.'
        );
});

test('synchronization inside database transaction is rejected', function () {
    $kategori = buatKategoriSinkronisasi();

    DB::beginTransaction();

    try {
        expect(fn() => $this->service->syncFolder($kategori))
            ->toThrow(
                RuntimeException::class,
                'Sinkronisasi Google Drive tidak boleh dijalankan di dalam transaksi database.'
            );
    } finally {
        DB::rollBack();
    }
});

test('changed category identity is rejected', function () {
    $kategori = buatKategoriSinkronisasi();

    DB::table('kategori_dokumen')
        ->where('id', $kategori->id)
        ->update([
            'storage_uuid' => (string) Str::uuid(),
        ]);

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Identitas kategori telah berubah.'
        );
});

test('main category receives a folder under root', function () {
    $kategori = buatKategoriSinkronisasi([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Laporan Hasil Audit',
    ]);

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    siapkanFolderKategori(
        $this->drive,
        $kategori,
        'folder-lha'
    );

    $folder = $this->service->ensureFolder($kategori);

    expect($folder->getId())->toBe('folder-lha')
        ->and($folder->getParents())->toBe(['root-test'])
        ->and($kategori->google_drive_folder_id)->toBe('folder-lha')
        ->and($kategori->fresh()->google_drive_folder_id)->toBe('folder-lha');
});

test('subcategory synchronizes its parent before creating its folder', function () {
    $parent = buatKategoriSinkronisasi([
        'kode_kategori' => 'LHA',
    ]);

    $child = buatKategoriSinkronisasi([
        'parent_id' => $parent->id,
        'kode_kategori' => 'OPS',
    ]);

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    siapkanFolderKategori(
        $this->drive,
        $parent,
        'folder-parent'
    );

    siapkanFolderKategori(
        $this->drive,
        $child,
        'folder-child',
        'folder-parent'
    );

    $folder = $this->service->ensureFolder($child);

    expect($folder->getId())->toBe('folder-child')
        ->and($folder->getParents())->toBe(['folder-parent'])
        ->and($parent->fresh()->google_drive_folder_id)->toBe('folder-parent')
        ->and($child->fresh()->google_drive_folder_id)->toBe('folder-child');
});

test('repeated synchronization does not create duplicate folders', function () {
    $kategori = buatKategoriSinkronisasi();

    $folder = buatFolderSinkronisasi(
        'folder-existing',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->twice()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->twice()
        ->with($kategori->storage_uuid)
        ->andReturn(null, $folder);

    $this->drive->shouldReceive('createCategoryFolder')
        ->once()
        ->with(
            $kategori->getGoogleDriveFolderName(),
            $kategori->storage_uuid,
            'root-test'
        )
        ->andReturn($folder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(5)
        ->with('folder-existing', $kategori->storage_uuid)
        ->andReturn($folder);

    $first = $this->service->ensureFolder($kategori);
    $second = $this->service->ensureFolder($kategori);

    expect($first->getId())->toBe($second->getId())
        ->and($kategori->fresh()->google_drive_folder_id)->toBe('folder-existing');
});

test('existing folder reference can be recovered using uuid', function () {
    $kategori = buatKategoriSinkronisasi();

    $folder = buatFolderSinkronisasi(
        'folder-recovered',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturn($folder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-recovered', $kategori->storage_uuid)
        ->andReturn($folder);

    $this->drive->shouldNotReceive('createCategoryFolder');

    $this->service->syncFolder($kategori);

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBe('folder-recovered');
});

test('category name change renames the existing folder', function () {
    $kategori = buatKategoriSinkronisasi([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Nama Lama',
        'google_drive_folder_id' => 'folder-lha',
    ]);

    $oldFolder = buatFolderSinkronisasi(
        'folder-lha',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $kategori->update([
        'nama_kategori' => 'Nama Baru',
    ]);

    $newFolder = buatFolderSinkronisasi(
        'folder-lha',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturn($oldFolder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-lha', $kategori->storage_uuid)
        ->andReturn($oldFolder, $oldFolder, $newFolder);

    $this->drive->shouldReceive('renameFolder')
        ->once()
        ->with(
            'folder-lha',
            '[LHA] Nama Baru',
            $kategori->storage_uuid
        )
        ->andReturn($newFolder);

    $folder = $this->service->syncFolder($kategori);

    expect($folder->getName())->toBe('[LHA] Nama Baru')
        ->and($folder->getId())->toBe('folder-lha');
});

test('category code change renames the existing folder', function () {
    $kategori = buatKategoriSinkronisasi([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Audit Internal',
        'google_drive_folder_id' => 'folder-audit',
    ]);

    $oldFolder = buatFolderSinkronisasi(
        'folder-audit',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $kategori->update([
        'kode_kategori' => 'AUDIT',
    ]);

    $newFolder = buatFolderSinkronisasi(
        'folder-audit',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturn($oldFolder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-audit', $kategori->storage_uuid)
        ->andReturn($oldFolder, $oldFolder, $newFolder);

    $this->drive->shouldReceive('renameFolder')
        ->once()
        ->with(
            'folder-audit',
            '[AUDIT] Audit Internal',
            $kategori->storage_uuid
        )
        ->andReturn($newFolder);

    $folder = $this->service->syncFolder($kategori);

    expect($folder->getName())->toBe('[AUDIT] Audit Internal')
        ->and($folder->getId())->toBe('folder-audit');
});

test('subcategory folder moves when parent category changes', function () {
    $parentA = buatKategoriSinkronisasi([
        'google_drive_folder_id' => 'folder-parent-a',
    ]);

    $parentB = buatKategoriSinkronisasi([
        'google_drive_folder_id' => 'folder-parent-b',
    ]);

    $child = buatKategoriSinkronisasi([
        'parent_id' => $parentA->id,
        'google_drive_folder_id' => 'folder-child',
    ]);

    $child->update([
        'parent_id' => $parentB->id,
    ]);

    $parentFolder = buatFolderSinkronisasi(
        'folder-parent-b',
        $parentB->getGoogleDriveFolderName(),
        'root-test',
        $parentB->storage_uuid
    );

    $oldFolder = buatFolderSinkronisasi(
        'folder-child',
        $child->getGoogleDriveFolderName(),
        'folder-parent-a',
        $child->storage_uuid
    );

    $newFolder = buatFolderSinkronisasi(
        'folder-child',
        $child->getGoogleDriveFolderName(),
        'folder-parent-b',
        $child->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($parentB->storage_uuid)
        ->andReturn($parentFolder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-parent-b', $parentB->storage_uuid)
        ->andReturn($parentFolder);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($child->storage_uuid)
        ->andReturn($oldFolder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-child', $child->storage_uuid)
        ->andReturn($oldFolder, $oldFolder, $newFolder);

    $this->drive->shouldReceive('moveFolder')
        ->once()
        ->with(
            'folder-child',
            'folder-parent-b',
            $child->storage_uuid
        )
        ->andReturn($newFolder);

    $folder = $this->service->syncFolder($child);

    expect($folder->getId())->toBe('folder-child')
        ->and($folder->getParents())->toBe(['folder-parent-b'])
        ->and($child->fresh()->parent_id)->toBe($parentB->id);
});

test('folder with mismatched uuid is rejected', function () {
    $kategori = buatKategoriSinkronisasi([
        'google_drive_folder_id' => 'folder-wrong',
    ]);

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturnNull();

    $this->drive->shouldReceive('assertCategoryFolder')
        ->once()
        ->with('folder-wrong', $kategori->storage_uuid)
        ->andThrow(
            RuntimeException::class,
            'Identitas folder Google Drive tidak sesuai dengan UUID kategori.'
        );

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Identitas folder Google Drive tidak sesuai dengan UUID kategori.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBe('folder-wrong');
});

test('duplicate category folders stop synchronization', function () {
    $kategori = buatKategoriSinkronisasi();

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andThrow(
            RuntimeException::class,
            'Ditemukan lebih dari satu folder untuk UUID kategori yang sama.'
        );

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Ditemukan lebih dari satu folder untuk UUID kategori yang sama.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBeNull();
});

test('invalid stored folder reference is not automatically replaced', function () {
    $kategori = buatKategoriSinkronisasi([
        'google_drive_folder_id' => 'folder-missing',
    ]);

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturnNull();

    $this->drive->shouldReceive('assertCategoryFolder')
        ->once()
        ->with('folder-missing', $kategori->storage_uuid)
        ->andThrow(
            RuntimeException::class,
            'Folder tidak ditemukan.'
        );

    $this->drive->shouldNotReceive('createCategoryFolder');

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Folder tidak ditemukan.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBe('folder-missing');
});

test('third level category cannot be synchronized', function () {
    $parent = buatKategoriSinkronisasi();

    $child = buatKategoriSinkronisasi([
        'parent_id' => $parent->id,
    ]);

    $grandchild = buatKategoriSinkronisasi([
        'parent_id' => $child->id,
    ]);

    expect(fn() => $this->service->syncFolder($grandchild))
        ->toThrow(
            RuntimeException::class,
            'Hierarki kategori hanya diperbolehkan sampai dua tingkat.'
        );
});

test('category cannot be its own parent', function () {
    $kategori = buatKategoriSinkronisasi();

    $kategori->update([
        'parent_id' => $kategori->id,
    ]);

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Kategori tidak dapat menjadi induk dirinya sendiri.'
        );
});

test('google drive failure does not save a folder reference', function () {
    $kategori = buatKategoriSinkronisasi();

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturnNull();

    $this->drive->shouldReceive('createCategoryFolder')
        ->once()
        ->with(
            $kategori->getGoogleDriveFolderName(),
            $kategori->storage_uuid,
            'root-test'
        )
        ->andThrow(
            RuntimeException::class,
            'Google Drive API tidak tersedia.'
        );

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Google Drive API tidak tersedia.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBeNull();
});

test('category changes during synchronization prevent saving stale reference', function () {
    $kategori = buatKategoriSinkronisasi();

    $folder = buatFolderSinkronisasi(
        'folder-stale',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturnNull();

    $this->drive->shouldReceive('createCategoryFolder')
        ->once()
        ->with(
            $kategori->getGoogleDriveFolderName(),
            $kategori->storage_uuid,
            'root-test'
        )
        ->andReturnUsing(function () use ($kategori, $folder) {
            DB::table('kategori_dokumen')
                ->where('id', $kategori->id)
                ->update([
                    'nama_kategori' => 'Nama Berubah',
                ]);

            return $folder;
        });

    $this->drive->shouldReceive('assertCategoryFolder')
        ->twice()
        ->with('folder-stale', $kategori->storage_uuid)
        ->andReturn($folder);

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Data kategori berubah selama sinkronisasi. Sinkronisasi perlu dijalankan ulang.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBeNull()
        ->and($kategori->fresh()->nama_kategori)
        ->toBe('Nama Berubah');
});

test('folder already referenced by another category is rejected', function () {
    $other = buatKategoriSinkronisasi([
        'google_drive_folder_id' => 'folder-shared',
    ]);

    $kategori = buatKategoriSinkronisasi();

    $folder = buatFolderSinkronisasi(
        'folder-shared',
        $kategori->getGoogleDriveFolderName(),
        'root-test',
        $kategori->storage_uuid
    );

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andReturn($this->root);

    $this->drive->shouldReceive('findCategoryFolder')
        ->once()
        ->with($kategori->storage_uuid)
        ->andReturn($folder);

    $this->drive->shouldReceive('assertCategoryFolder')
        ->times(3)
        ->with('folder-shared', $kategori->storage_uuid)
        ->andReturn($folder);

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Folder Google Drive sudah digunakan oleh kategori lain.'
        );

    expect($kategori->fresh()->google_drive_folder_id)
        ->toBeNull()
        ->and($other->fresh()->google_drive_folder_id)
        ->toBe('folder-shared');
});

test('synchronization failure releases the category lock', function () {
    $kategori = buatKategoriSinkronisasi();

    $this->drive->shouldReceive('ensureRootFolder')
        ->once()
        ->andThrow(
            RuntimeException::class,
            'Google Drive tidak tersedia.'
        );

    expect(fn() => $this->service->syncFolder($kategori))
        ->toThrow(
            RuntimeException::class,
            'Google Drive tidak tersedia.'
        );

    $lock = Cache::lock(
        'sidokspi:google-drive:kategori',
        10
    );

    $acquired = $lock->get();

    try {
        expect($acquired)->toBeTrue();
    } finally {
        if ($acquired) {
            $lock->release();
        }
    }
});
