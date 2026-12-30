<?php

use App\Models\KategoriDokumen;
use Illuminate\Support\Str;

function buatKategoriStorage(array $attributes = []): KategoriDokumen
{
    return KategoriDokumen::create(array_merge([
        'kode_kategori' => strtoupper(Str::random(8)),
        'nama_kategori' => 'Kategori Pengujian',
        'status' => 'aktif',
    ], $attributes));
}

test('category automatically receives a valid storage uuid', function () {
    $kategori = buatKategoriStorage();

    expect($kategori->storage_uuid)->not->toBeNull()
        ->and(Str::isUuid($kategori->storage_uuid))->toBeTrue()
        ->and($kategori->hasStorageIdentity())->toBeTrue();
});

test('each category receives a different storage uuid', function () {
    $kategoriA = buatKategoriStorage();
    $kategoriB = buatKategoriStorage();

    expect($kategoriA->storage_uuid)
        ->not->toBe($kategoriB->storage_uuid);
});

test('storage uuid remains unchanged when category is updated', function () {
    $kategori = buatKategoriStorage();

    $uuid = $kategori->storage_uuid;

    $kategori->update([
        'kode_kategori' => 'UPDATED',
        'nama_kategori' => 'Kategori Baru',
        'status' => 'nonaktif',
    ]);

    expect($kategori->fresh()->storage_uuid)->toBe($uuid);
});

test('storage uuid remains unchanged when category parent is updated', function () {
    $parent = buatKategoriStorage();
    $kategori = buatKategoriStorage();

    $uuid = $kategori->storage_uuid;

    $kategori->update([
        'parent_id' => $parent->id,
    ]);

    expect($kategori->fresh()->storage_uuid)->toBe($uuid);
});

test('storage uuid cannot be modified through model update', function () {
    $kategori = buatKategoriStorage();

    $kategori->storage_uuid = (string) Str::uuid();

    expect(fn() => $kategori->save())
        ->toThrow(
            LogicException::class,
            'Identitas penyimpanan kategori tidak dapat diubah.'
        );
});

test('storage uuid cannot be assigned through mass assignment', function () {
    $uuid = (string) Str::uuid();

    $kategori = buatKategoriStorage([
        'storage_uuid' => $uuid,
    ]);

    expect($kategori->storage_uuid)->not->toBe($uuid)
        ->and($kategori->hasStorageIdentity())->toBeTrue();
});

test('new category does not have a google drive folder reference', function () {
    $kategori = buatKategoriStorage();

    expect($kategori->hasGoogleDriveFolder())->toBeFalse();
});

test('category recognizes its google drive folder reference', function () {
    $kategori = buatKategoriStorage([
        'google_drive_folder_id' => 'test-folder-id',
    ]);

    expect($kategori->hasGoogleDriveFolder())->toBeTrue();
});

test('active main category without children can receive documents', function () {
    $kategori = buatKategoriStorage();

    expect($kategori->isKategoriUtama())->toBeTrue()
        ->and($kategori->hasSubkategori())->toBeFalse()
        ->and($kategori->canReceiveDocuments())->toBeTrue();
});

test('main category with children cannot receive documents', function () {
    $parent = buatKategoriStorage();

    buatKategoriStorage([
        'parent_id' => $parent->id,
    ]);

    expect($parent->hasSubkategori())->toBeTrue()
        ->and($parent->canReceiveDocuments())->toBeFalse();
});

test('inactive main category cannot receive documents', function () {
    $kategori = buatKategoriStorage([
        'status' => 'nonaktif',
    ]);

    expect($kategori->isActive())->toBeFalse()
        ->and($kategori->canReceiveDocuments())->toBeFalse();
});

test('active subcategory with active parent can receive documents', function () {
    $parent = buatKategoriStorage();

    $child = buatKategoriStorage([
        'parent_id' => $parent->id,
    ]);

    expect($child->isSubkategori())->toBeTrue()
        ->and($child->canReceiveDocuments())->toBeTrue();
});

test('inactive subcategory cannot receive documents', function () {
    $parent = buatKategoriStorage();

    $child = buatKategoriStorage([
        'parent_id' => $parent->id,
        'status' => 'nonaktif',
    ]);

    expect($child->canReceiveDocuments())->toBeFalse();
});

test('active subcategory with inactive parent cannot receive documents', function () {
    $parent = buatKategoriStorage([
        'status' => 'nonaktif',
    ]);

    $child = buatKategoriStorage([
        'parent_id' => $parent->id,
    ]);

    expect($child->canReceiveDocuments())->toBeFalse();
});

test('main category with only inactive children cannot receive documents', function () {
    $parent = buatKategoriStorage();

    buatKategoriStorage([
        'parent_id' => $parent->id,
        'status' => 'nonaktif',
    ]);

    expect($parent->hasSubkategori())->toBeTrue()
        ->and($parent->canReceiveDocuments())->toBeFalse();
});

test('main category can receive documents after its last child is deleted', function () {
    $parent = buatKategoriStorage();

    $child = buatKategoriStorage([
        'parent_id' => $parent->id,
    ]);

    expect($parent->canReceiveDocuments())->toBeFalse();

    $child->delete();

    expect($parent->canReceiveDocuments())->toBeTrue();
});

test('invalid third level category cannot receive documents', function () {
    $parent = buatKategoriStorage();

    $child = buatKategoriStorage([
        'parent_id' => $parent->id,
    ]);

    $grandchild = buatKategoriStorage([
        'parent_id' => $child->id,
    ]);

    expect($child->canReceiveDocuments())->toBeFalse()
        ->and($grandchild->canReceiveDocuments())->toBeFalse();
});

test('unsaved category cannot receive documents', function () {
    $kategori = new KategoriDokumen([
        'status' => 'aktif',
    ]);

    expect($kategori->canReceiveDocuments())->toBeFalse();
});

test('category generates consistent google drive folder name', function () {
    $kategori = buatKategoriStorage([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Laporan Hasil Audit',
    ]);

    expect($kategori->getGoogleDriveFolderName())
        ->toBe('[LHA] Laporan Hasil Audit');
});

test('folder name follows category code and name changes', function () {
    $kategori = buatKategoriStorage([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Laporan Hasil Audit',
    ]);

    $kategori->update([
        'kode_kategori' => 'AUDIT',
        'nama_kategori' => 'Audit Internal',
    ]);

    expect($kategori->getGoogleDriveFolderName())
        ->toBe('[AUDIT] Audit Internal');
});
