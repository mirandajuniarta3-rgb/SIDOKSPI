<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\SuratKeputusan;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->admin = User::factory()->createOne([
        'role' => 'admin',
    ]);

    $this->staf = User::factory()->createOne([
        'role' => 'staf_spi',
    ]);

    $this->kategori = KategoriDokumen::create([
        'kode_kategori' => 'PKPT',
        'nama_kategori' => 'Program Kerja Pengawasan',
    ]);

    $this->dokumen = Dokumen::create([
        'kategori_id' => $this->kategori->id,
        'uploader_id' => $this->admin->id,
        'nomor_dokumen' => 'SPI-TAHUNAN-DOK',
        'judul' => 'Dokumen Rencana Audit',
        'status' => 'aktif',
    ]);

    $this->suratKeputusan = SuratKeputusan::create([
        'kategori_id' => $this->kategori->id,
        'uploader_id' => $this->admin->id,
        'nomor_sk' => 'SPI-TAHUNAN-SK',
        'judul' => 'Surat Keputusan Tim Audit',
        'nama_file' => 'sk-tahunan.pdf',
        'path_file' => 'sk/sk-tahunan.pdf',
        'status' => 'aktif',
    ]);

    Dokumen::create([
        'kategori_id' => $this->kategori->id,
        'uploader_id' => $this->admin->id,
        'nomor_dokumen' => 'DOK-LAIN-001',
        'judul' => 'Laporan Pemeriksaan Operasional',
        'status' => 'aktif',
    ]);
});

test('administrators can search documents and decisions by number', function () {
    actingAs($this->admin)
        ->getJson(route('pencarian.index', [
            'search' => 'SPI-TAHUNAN',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'results')
        ->assertJsonFragment([
            'type' => 'Dokumen',
            'title' => 'Dokumen Rencana Audit',
            'number' => 'SPI-TAHUNAN-DOK',
            'status' => 'aktif',
            'url' => route('dokumen.show', $this->dokumen->id),
        ])
        ->assertJsonFragment([
            'type' => 'Surat Keputusan',
            'title' => 'Surat Keputusan Tim Audit',
            'number' => 'SPI-TAHUNAN-SK',
            'status' => 'aktif',
            'url' => route('sk.show', $this->suratKeputusan->id),
        ])
        ->assertJsonMissing([
            'number' => 'DOK-LAIN-001',
        ]);
});

test('administrators can search documents and decisions by title', function () {
    actingAs($this->admin)
        ->getJson(route('pencarian.index', [
            'search' => 'Audit',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'results')
        ->assertJsonFragment([
            'title' => 'Dokumen Rencana Audit',
        ])
        ->assertJsonFragment([
            'title' => 'Surat Keputusan Tim Audit',
        ]);
});

test('spi staff can use global search', function () {
    actingAs($this->staf)
        ->getJson(route('pencarian.index', [
            'search' => 'SPI-TAHUNAN',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'results');
});

test('global search requires at least two characters', function () {
    actingAs($this->admin)
        ->getJson(route('pencarian.index', [
            'search' => 'A',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 0)
        ->assertJsonPath('message', 'Masukkan minimal 2 karakter.')
        ->assertJsonCount(0, 'results');
});

test('global search returns empty results when no records match', function () {
    actingAs($this->admin)
        ->getJson(route('pencarian.index', [
            'search' => 'TIDAK-DITEMUKAN-123',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 0)
        ->assertJsonCount(0, 'results');
});

test('global search trims whitespace from the keyword', function () {
    actingAs($this->admin)
        ->getJson(route('pencarian.index', [
            'search' => '  SPI-TAHUNAN  ',
        ]))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonCount(2, 'results');
});

test('auditee can use global search', function () {
    $user = User::factory()->createOne([
        'role' => 'auditee',
    ]);

    actingAs($user)
        ->getJson(route('pencarian.index', [
            'search' => 'Audit',
        ]))
        ->assertOk();
});

test('guests cannot use global search', function () {
    get(route('pencarian.index', [
        'search' => 'Audit',
    ]))->assertRedirect(route('login'));
});
