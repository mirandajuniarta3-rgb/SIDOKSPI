<?php

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\SuratKeputusan;
use App\Models\User;
use App\Services\GoogleDrive\GoogleDriveDokumenService;
use App\Services\GoogleDrive\GoogleDriveSuratKeputusanService;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->staff = User::factory()->create(['role' => 'staf_spi']);
    $this->auditee = User::factory()->create(['role' => 'auditee']);
    $this->category = KategoriDokumen::create([
        'kode_kategori' => 'ACT',
        'nama_kategori' => 'Aktif',
        'status' => 'aktif',
    ]);
    $this->doc = Dokumen::create([
        'kategori_id' => $this->category->id, 'uploader_id' => $this->admin->id,
        'nomor_dokumen' => 'DOK-ACT', 'judul' => 'Dokumen Aktif',
        'tanggal_dokumen' => today(), 'tahun' => today()->year,
    ]);
    $this->sk = SuratKeputusan::create([
        'kategori_id' => $this->category->id, 'uploader_id' => $this->admin->id,
        'nomor_sk' => 'SK-ACT', 'judul' => 'Surat Keputusan Aktif',
        'tentang' => 'Contoh surat keputusan pengawasan internal.',
        'tanggal_penetapan' => today(), 'tahun' => today()->year,
    ]);
    // Explicit mocks: these tests never use real Google Drive.
    $this->docDrive = Mockery::mock(GoogleDriveDokumenService::class);
    $this->skDrive = Mockery::mock(GoogleDriveSuratKeputusanService::class);
    $this->app->instance(GoogleDriveDokumenService::class, $this->docDrive);
    $this->app->instance(GoogleDriveSuratKeputusanService::class, $this->skDrive);
});

test('staff can archive both kinds and archives stay locked even for admin', function () {
    expect($this->doc->status)->toBe('aktif')
        ->and($this->sk->status)->toBe('aktif');

    $this->actingAs($this->staff)->delete(route('dokumen.destroy', $this->doc))->assertForbidden();
    $this->actingAs($this->staff)->delete(route('sk.destroy', $this->sk))->assertForbidden();
    $this->post(route('dokumen.archive', $this->doc))->assertRedirect(route('dokumen.arsip'));
    $this->post(route('sk.simpanArsip', $this->sk))->assertRedirect(route('sk.arsip'));
    expect($this->doc->fresh()->status)->toBe('arsip')
        ->and($this->sk->fresh()->status)->toBe('arsip')
        ->and($this->doc->fresh()->archived_at)->not->toBeNull()
        ->and($this->sk->fresh()->archived_at)->not->toBeNull();

    $this->actingAs($this->admin);
    foreach (['dokumen' => $this->doc, 'sk' => $this->sk] as $prefix => $record) {
        $this->get(route($prefix.'.edit', $record))->assertForbidden();
        $this->put(route($prefix.'.update', $record), [])->assertForbidden();
        $this->delete(route($prefix.'.destroy', $record))->assertForbidden();
        $this->patch(route($prefix.'.updateStatus', $record), ['status' => 'aktif'])->assertForbidden();
    }
    $this->post(route('dokumen.restore', $this->doc))->assertForbidden();
    $this->docDrive->shouldNotHaveReceived('trash');
    $this->skDrive->shouldNotHaveReceived('trash');
});

test('admin can delete an active SK and active document while preserving activity history', function () {
    $this->actingAs($this->admin);
    $this->delete(route('dokumen.destroy', $this->doc))->assertRedirect(route('file-explorer.index'));
    $this->delete(route('sk.destroy', $this->sk))->assertRedirect(route('file-explorer.index'));
    $this->assertDatabaseMissing('dokumen', ['id' => $this->doc->id]);
    $this->assertDatabaseMissing('surat_keputusan', ['id' => $this->sk->id]);
    $this->assertDatabaseHas('log_aktivitas', ['user_id' => $this->admin->id, 'aksi' => 'hapus_dokumen']);
    $this->assertDatabaseHas('log_aktivitas', ['user_id' => $this->admin->id, 'aksi' => 'hapus_sk']);
});

test('auditee has read only access and activity log, staff cannot access admin pages', function () {
    $this->docDrive->shouldReceive('exists')->andReturn(false);
    $this->skDrive->shouldReceive('exists')->andReturn(false);
    $this->actingAs($this->auditee);
    $this->get(route('file-explorer.index', ['jenis' => 'dokumen']))->assertOk()
        ->assertDontSee('title="Hapus"', false)->assertDontSee('title="Arsipkan"', false);
    $this->get(route('dokumen.show', $this->doc))->assertOk();
    $this->get(route('sk.show', $this->sk))->assertOk();
    $this->get(route('log-aktivitas.index'))->assertOk();
    foreach (['dokumen' => $this->doc, 'sk' => $this->sk] as $prefix => $record) {
        $this->get(route($prefix.'.create'))->assertForbidden();
        $this->post(route($prefix.'.store'), [])->assertForbidden();
        $this->get(route($prefix.'.edit', $record))->assertForbidden();
        $this->put(route($prefix.'.update', $record), [])->assertForbidden();
        $this->delete(route($prefix.'.destroy', $record))->assertForbidden();
    }
    $this->post(route('dokumen.archive', $this->doc))->assertForbidden();
    $this->post(route('sk.simpanArsip', $this->sk))->assertForbidden();
    $this->get(route('pengguna.index'))->assertForbidden();
    $this->actingAs($this->staff)->get(route('log-aktivitas.index'))->assertForbidden();
    $this->get(route('pengguna.index'))->assertForbidden();
    $this->get(route('file-explorer.index', ['jenis' => 'sk']))->assertOk()
        ->assertSee('title="Arsipkan"', false)->assertDontSee('title="Hapus"', false);
});

test('detail audit is admin only and archive column is separate for managing roles', function () {
    $this->docDrive->shouldReceive('exists')->andReturn(false);
    $this->skDrive->shouldReceive('exists')->andReturn(false);

    foreach ([$this->admin, $this->staff, $this->auditee] as $actor) {
        $this->actingAs($actor);
        foreach (['dokumen' => $this->doc, 'sk' => $this->sk] as $prefix => $record) {
            $response = $this->get(route($prefix.'.show', $record))->assertOk();
            if ($actor->role === 'admin') {
                $response->assertSee('Integritas &amp; Audit', false)
                    ->assertSee('data-confirm-kind="delete"', false);
            } else {
                $response->assertDontSee('Integritas &amp; Audit', false)
                    ->assertDontSee('data-confirm-kind="delete"', false);
            }
            if ($actor->role === 'auditee') {
                $response->assertDontSee('data-confirm-kind="archive"', false);
            } else {
                $response->assertSee('data-confirm-kind="archive"', false);
            }
        }
        $table = $this->get(route('file-explorer.index', ['kategori' => $this->category->id]))->assertOk();
        if ($actor->role === 'auditee') {
            $table->assertDontSee('class="sid-archive-column"', false);
        } else {
            $table->assertSee('class="sid-archive-column"', false);
        }
    }
});

test('both new uploads always become active and ignore client status', function () {
    $metadata = ['storage_provider' => 'google_drive', 'path_file' => null, 'mime_type' => 'application/pdf',
        'checksum_sha256' => hash('sha256','sample'), 'ukuran_kb' => 1];
    $this->docDrive->shouldReceive('upload')->once()->andReturn($metadata + ['google_drive_file_id' => 'doc-new']);
    $this->skDrive->shouldReceive('upload')->once()->andReturn($metadata + ['google_drive_file_id' => 'sk-new']);
    $this->actingAs($this->staff);
    $this->post(route('dokumen.store'), [
        'kategori_id' => $this->category->id, 'nomor_dokumen' => 'DOK-NEW',
        'judul' => 'Dokumen baru', 'tanggal_dokumen' => today()->toDateString(),
        'tahun' => today()->year, 'status' => 'arsip',
        'file' => UploadedFile::fake()->create('scan.pdf', 1, 'application/pdf'),
    ])->assertSessionHas('success');
    $this->post(route('sk.store'), [
        'kategori_id' => $this->category->id, 'nomor_sk' => 'SK-NEW', 'judul' => 'Surat Keputusan Baru',
        'tentang' => 'Surat keputusan baru untuk pengawasan.', 'tanggal_penetapan' => today()->toDateString(),
        'status' => 'arsip', 'file' => UploadedFile::fake()->create('scan.pdf', 1, 'application/pdf'),
    ])->assertSessionHas('success');
    $this->assertDatabaseHas('dokumen', ['nomor_dokumen' => 'DOK-NEW', 'status' => 'aktif']);
    $this->assertDatabaseHas('surat_keputusan', ['nomor_sk' => 'SK-NEW', 'status' => 'aktif']);
});

test('replacement uploads before swapping references and cleans previous file after commit', function () {
    $this->doc->update(['storage_provider' => 'google_drive', 'google_drive_file_id' => 'old-file',
        'nama_file' => 'old.pdf', 'checksum_sha256' => hash('sha256', 'old')]);
    $this->docDrive->shouldReceive('upload')->once()->andReturn([
        'storage_provider' => 'google_drive', 'google_drive_file_id' => 'new-file',
        'path_file' => null, 'mime_type' => 'application/pdf', 'ukuran_kb' => 1,
        'checksum_sha256' => hash('sha256', 'new'),
    ]);
    $this->docDrive->shouldReceive('trash')->once()->withArgs(function ($previous) {
        return $previous->google_drive_file_id === 'old-file'
            && $this->doc->fresh()->google_drive_file_id === 'new-file';
    });
    $this->actingAs($this->staff)->put(route('dokumen.update', $this->doc), [
        'nomor_dokumen' => $this->doc->nomor_dokumen, 'judul' => 'Updated file',
        'tanggal_dokumen' => today()->toDateString(), 'tahun' => today()->year,
        'file' => UploadedFile::fake()->create('replacement.pdf', 1, 'application/pdf'),
    ])->assertSessionHas('success');
    expect($this->doc->fresh()->google_drive_file_id)->toBe('new-file')
        ->and($this->doc->fresh()->status)->toBe('aktif');
});

test('failed drive deletion must not remove active metadata', function () {
    $this->sk->update(['storage_provider' => 'google_drive', 'google_drive_file_id' => 'sk-drive',
        'checksum_sha256' => hash('sha256', 'old'), 'nama_file' => 'sk.pdf']);
    $this->skDrive->shouldReceive('trash')->once()->andThrow(new RuntimeException('Drive unavailable'));
    $this->actingAs($this->admin)->delete(route('sk.destroy', $this->sk))->assertSessionHas('error');
    $this->assertDatabaseHas('surat_keputusan', ['id' => $this->sk->id, 'status' => 'aktif']);
});
