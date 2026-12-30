<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\SuratKeputusan;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('administrators are redirected to the administration dashboard', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertRedirect(route('dashboard.admin'));
});

test('spi staff are redirected to file explorer from both dashboard routes', function () {
    $staf = User::factory()->createOne([
        'role' => 'staf_spi',
    ]);

    actingAs($staf)
        ->get(route('dashboard'))
        ->assertRedirect(route('file-explorer.index'));

    get(route('dashboard.staf'))->assertRedirect(route('file-explorer.index'));
    get(route('file-explorer.index'))->assertOk()
        ->assertDontSee('title="Dashboard"', false);
});

test('administrators can view the operational dashboard', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $kategori = KategoriDokumen::create([
        'kode_kategori' => 'LHA',
        'nama_kategori' => 'Laporan Hasil Audit',
    ]);

    Dokumen::create([
        'kategori_id' => $kategori->id,
        'uploader_id' => $admin->id,
        'nomor_dokumen' => 'DOK/SPI/001',
        'judul' => 'Laporan Audit Tahunan',
        'tanggal_dokumen' => today(),
        'tahun' => today()->year,
        'status' => 'arsip',
    ]);

    SuratKeputusan::create([
        'kategori_id' => $kategori->id,
        'uploader_id' => $admin->id,
        'nomor_sk' => 'SK/001',
        'judul' => 'Penetapan Tim Audit',
        'tanggal_penetapan' => today(),
        'tahun' => today()->year,
        'nama_file' => 'sk-001.pdf',
        'path_file' => 'sk/sk-001.pdf',
        'status' => 'aktif',
    ]);

    actingAs($admin)
        ->get(route('dashboard.admin'))
        ->assertOk()
        ->assertViewIs('dashboard.index')
        ->assertSee('Dashboard Utama SPI')
        ->assertSee('Total Dokumen')
        ->assertSee('Surat Keputusan')
        ->assertSee('Unggahan Bulan Ini')
        ->assertSee('Diarsipkan')
        ->assertSee('Unggahan per Bulan')
        ->assertSee('Berkas per Kategori')
        ->assertSee('Laporan Hasil Audit')
        ->assertViewHas('totalDokumen', 1)
        ->assertViewHas('totalSk', 1)
        ->assertViewHas('dokumenDiarsipkan', 1)
        ->assertViewHas('dokumenBulanIni', 1)
        ->assertViewHas('dokumenAktif', 0)
        ->assertViewHas('skArsip', 0)
        ->assertViewHas('uploadsPerBulan', function ($uploads) {
            return $uploads->count() === 12
                && $uploads->sum('total') === 2;
        });
});

test('spi staff cannot access the administration dashboard', function () {
    $staf = User::factory()->createOne([
        'role' => 'staf_spi',
    ]);

    actingAs($staf)
        ->get(route('dashboard.admin'))
        ->assertForbidden();
});

test('administrators cannot access the staff dashboard', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    actingAs($admin)
        ->get(route('dashboard.staf'))
        ->assertForbidden();
});

test('auditee dashboard redirects to file explorer', function () {
    $user = User::factory()->createOne([
        'role' => 'auditee',
    ]);

    actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('file-explorer.index'));
});

test('unsupported roles cannot access the administration dashboard', function () {
    $user = User::factory()->createOne([
        'role' => 'auditee',
    ]);

    actingAs($user)
        ->get(route('dashboard.admin'))
        ->assertForbidden();
});

test('guests are redirected from the dashboard route to login', function () {
    get(route('dashboard'))
        ->assertRedirect(route('login'));
});

test('guests cannot access the administration dashboard', function () {
    get(route('dashboard.admin'))
        ->assertRedirect(route('login'));
});

test('guests cannot access the staff dashboard', function () {
    get(route('dashboard.staf'))
        ->assertRedirect(route('login'));
});
