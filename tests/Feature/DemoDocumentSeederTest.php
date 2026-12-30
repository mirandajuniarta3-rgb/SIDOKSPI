<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

test('database seeder creates an idempotent document dataset for the list page', function () {
    seed(DatabaseSeeder::class);

    expect(Dokumen::count())->toBe(120)
        ->and(Dokumen::where('status', 'aktif')->count())->toBe(98)
        ->and(Dokumen::where('status', 'arsip')->count())->toBe(22)
        ->and(KategoriDokumen::count())->toBe(5);

    $categoryUuids = KategoriDokumen::query()
        ->orderBy('kode_kategori')
        ->pluck('storage_uuid', 'kode_kategori');

    expect($categoryUuids->count())->toBe(5)
        ->and($categoryUuids->unique()->count())->toBe(5)
        ->and($categoryUuids->every(
            fn($uuid) => is_string($uuid) && Str::isUuid($uuid)
        ))->toBeTrue();

    $archivedDocument = Dokumen::where('status', 'arsip')->firstOrFail();

    expect($archivedDocument->archived_at)->not->toBeNull()
        ->and($archivedDocument->retensi_tahun)->toBe(5);

    $admin = User::where('email', 'test@example.com')->firstOrFail();

    actingAs($admin)
        ->get(route('file-explorer.index', ['jenis' => 'dokumen', 'search' => 'DOK/SPI/2024/11-042']))
        ->assertOk()
        ->assertSee('DOK/SPI/2024/11-042')
        ->assertSee('LHA Operasional Izin Perdagangan Air Bersih');

    actingAs($admin)
        ->get(route('dokumen.arsip'))
        ->assertOk()
        ->assertSee('22 Berkas')
        ->assertSee('Retensi Rata-rata')
        ->assertSee('5');

    seed(DatabaseSeeder::class);

    expect(Dokumen::count())->toBe(120)
        ->and(Dokumen::where('status', 'aktif')->count())->toBe(98)
        ->and(Dokumen::where('status', 'arsip')->count())->toBe(22)
        ->and(KategoriDokumen::count())->toBe(5);

    $currentCategoryUuids = KategoriDokumen::query()
        ->orderBy('kode_kategori')
        ->pluck('storage_uuid', 'kode_kategori');

    expect($currentCategoryUuids->toArray())
        ->toBe($categoryUuids->toArray());
});
