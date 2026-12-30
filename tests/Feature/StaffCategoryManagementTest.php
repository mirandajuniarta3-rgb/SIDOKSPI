<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\SuratKeputusan;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveKategoriService;
use App\Services\GoogleDrive\GoogleDriveService;
use Google\Service\Drive\DriveFile;

beforeEach(function () {
    $this->staff = User::factory()->create(['role' => 'staf_spi']);
    $this->auditee = User::factory()->create(['role' => 'auditee']);
    $this->category = KategoriDokumen::create([
        'kode_kategori' => 'STAF',
        'nama_kategori' => 'Kategori staf',
        'status' => 'aktif',
    ]);
    $this->folders = Mockery::mock(GoogleDriveKategoriService::class);
    $this->drive = Mockery::mock(GoogleDriveService::class);
    $this->app->instance(GoogleDriveKategoriService::class, $this->folders);
    $this->app->instance(GoogleDriveService::class, $this->drive);
});

test('staff can create and edit parent and child categories and delete only empty categories', function () {
    $this->folders->shouldReceive('syncFolder')->times(4)->andReturn(new DriveFile());
    $this->drive->shouldReceive('findCategoryFolder')->twice()->andReturn(null);
    $this->actingAs($this->staff);
    $this->get(route('kategori.index'))->assertOk();
    $this->get(route('kategori.create'))->assertOk();
    $this->post(route('kategori.store'), [
        'kode_kategori' => 'PAR', 'nama_kategori' => 'Induk baru', 'status' => 'aktif',
    ])->assertSessionHas('success');
    $parent = KategoriDokumen::where('kode_kategori', 'PAR')->firstOrFail();
    $this->post(route('kategori.store'), [
        'parent_id' => $parent->id, 'kode_kategori' => 'CHD',
        'nama_kategori' => 'Sub baru', 'status' => 'aktif',
    ])->assertSessionHas('success');
    $child = KategoriDokumen::where('kode_kategori', 'CHD')->firstOrFail();
    $this->get(route('kategori.edit', $parent))->assertOk();
    $this->get(route('kategori.edit', $child))->assertOk();
    $this->putJson(route('kategori.update', $parent), ['nama_kategori' => 'Induk edit'])->assertOk();
    $this->putJson(route('kategori.update', $child), ['nama_kategori' => 'Sub edit'])->assertOk();
    expect($child->fresh()->nama_kategori)->toBe('Sub edit')
        ->and($parent->fresh()->nama_kategori)->toBe('Induk edit');
    $this->deleteJson(route('kategori.destroy', $parent))->assertUnprocessable();
    $this->deleteJson(route('kategori.destroy', $child))->assertOk();
    $this->deleteJson(route('kategori.destroy', $parent))->assertOk();
    $this->assertDatabaseMissing('kategori_dokumen', ['id' => $child->id]);
    $this->assertDatabaseMissing('kategori_dokumen', ['id' => $parent->id]);
});

test('staff cannot delete categories containing active or archived files of either kind', function () {
    $this->actingAs($this->staff);
    foreach (['aktif', 'arsip'] as $status) {
        $doc = Dokumen::create([
            'kategori_id' => $this->category->id, 'uploader_id' => $this->staff->id,
            'nomor_dokumen' => 'D-'.$status, 'judul' => 'Dokumen', 'status' => $status,
        ]);
        $this->deleteJson(route('kategori.destroy', $this->category))->assertUnprocessable();
        $doc->delete();
        $sk = SuratKeputusan::create([
            'kategori_id' => $this->category->id, 'uploader_id' => $this->staff->id,
            'nomor_sk' => 'S-'.$status, 'judul' => 'Surat keputusan', 'status' => $status,
        ]);
        $this->deleteJson(route('kategori.destroy', $this->category))->assertUnprocessable();
        $sk->delete();
    }
    $this->drive->shouldNotHaveReceived('findCategoryFolder');
    $this->assertDatabaseHas('kategori_dokumen', ['id' => $this->category->id]);
});

test('auditee cannot manage categories and staff remains blocked from admin user management', function () {
    $this->actingAs($this->auditee);
    $this->get(route('kategori.index'))->assertForbidden();
    $this->get(route('kategori.create'))->assertForbidden();
    $this->post(route('kategori.store'), [])->assertForbidden();
    $this->get(route('kategori.edit', $this->category))->assertForbidden();
    $this->put(route('kategori.update', $this->category), [])->assertForbidden();
    $this->delete(route('kategori.destroy', $this->category))->assertForbidden();
    $this->actingAs($this->staff)->get(route('pengguna.index'))->assertForbidden();
});
