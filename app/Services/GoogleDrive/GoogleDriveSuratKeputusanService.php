<?php

namespace App\Services\GoogleDrive;

use App\Models\KategoriDokumen;
use App\Models\SuratKeputusan;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GoogleDriveSuratKeputusanService
{
    public function __construct(
        private GoogleDriveService $googleDriveService,
        private GoogleDriveKategoriService $kategoriService
    ) {}

    public function upload(
        KategoriDokumen $kategori,
        UploadedFile $file,
        string $name
    ): array {
        if (! $kategori->canReceiveDocuments()) {
            throw new RuntimeException(
                'Kategori tidak dapat menerima Surat Keputusan.'
            );
        }

        $folder = $this->kategoriService->ensureFolder($kategori);

        $path = $file->getRealPath();

        $content = file_get_contents($path);
        $checksum = hash_file('sha256', $path);
        $mimeType = $file->getMimeType();

        if ($content === false || $checksum === false) {
            throw new RuntimeException(
                'Berkas Surat Keputusan gagal dibaca.'
            );
        }

        if ($mimeType !== 'application/pdf') {
            throw new RuntimeException(
                'Berkas Surat Keputusan harus berformat PDF.'
            );
        }

        $metadata = new DriveFile([
            'name' => $name,
            'parents' => [$folder->getId()],
            'appProperties' => [
                'sidokspi_app' => 'SIDOKSPI',
                'sidokspi_type' => 'surat_keputusan',
                'sidokspi_category_uuid' => $kategori->storage_uuid,
                'sidokspi_checksum' => $checksum,
            ],
        ]);

        $uploaded = $this->googleDriveService
            ->getDrive()
            ->files
            ->create($metadata, [
                'data' => $content,
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'fields' => 'id,name,mimeType,size,parents,appProperties',
            ]);

        if (blank($uploaded->getId())) {
            throw new RuntimeException(
                'Google Drive tidak mengembalikan ID Surat Keputusan.'
            );
        }

        return [
            'storage_provider' => SuratKeputusan::STORAGE_GOOGLE_DRIVE,
            'google_drive_file_id' => $uploaded->getId(),
            'path_file' => null,
            'mime_type' => $mimeType,
            'checksum_sha256' => $checksum,
            'ukuran_kb' => (int) ceil($file->getSize() / 1024),
        ];
    }

    public function getFile(string $fileId): DriveFile
    {
        if (blank($fileId)) {
            throw new RuntimeException(
                'ID Surat Keputusan Google Drive tidak valid.'
            );
        }

        $file = $this->googleDriveService
            ->getDrive()
            ->files
            ->get($fileId, [
                'fields' => 'id,name,mimeType,size,trashed,parents,appProperties',
            ]);

        $properties = $file->getAppProperties() ?? [];

        if (
            ($properties['sidokspi_app'] ?? null) !== 'SIDOKSPI'
            || ($properties['sidokspi_type'] ?? null) !== 'surat_keputusan'
        ) {
            throw new RuntimeException(
                'File bukan Surat Keputusan SIDOKSPI.'
            );
        }

        return $file;
    }

    public function assertSuratKeputusan(
        SuratKeputusan $suratKeputusan
    ): DriveFile {
        if (
            ! $suratKeputusan->isGoogleDriveStorage()
            || ! $suratKeputusan->hasStorageReference()
        ) {
            throw new RuntimeException(
                'Referensi penyimpanan Surat Keputusan tidak valid.'
            );
        }

        $file = $this->getFile(
            $suratKeputusan->google_drive_file_id
        );

        $properties = $file->getAppProperties() ?? [];

        if (
            ! $suratKeputusan->kategori
            || blank($suratKeputusan->checksum_sha256)
            || ($properties['sidokspi_category_uuid'] ?? null)
            !== $suratKeputusan->kategori->storage_uuid
            || ($properties['sidokspi_checksum'] ?? null)
            !== $suratKeputusan->checksum_sha256
            || $file->getMimeType() !== 'application/pdf'
        ) {
            throw new RuntimeException(
                'Identitas Surat Keputusan Google Drive tidak sesuai.'
            );
        }

        return $file;
    }

    public function exists(
        SuratKeputusan $suratKeputusan
    ): bool {
        if (! $suratKeputusan->hasStorageReference()) {
            return false;
        }

        if ($suratKeputusan->isLocalStorage()) {
            return Storage::disk('public')
                ->exists($suratKeputusan->path_file);
        }

        try {
            return ! $this
                ->assertSuratKeputusan($suratKeputusan)
                ->getTrashed();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function read(
        SuratKeputusan $suratKeputusan
    ): string {
        if (! $suratKeputusan->hasStorageReference()) {
            throw new RuntimeException(
                'Referensi file Surat Keputusan tidak tersedia.'
            );
        }

        if ($suratKeputusan->isLocalStorage()) {
            $content = Storage::disk('public')
                ->get($suratKeputusan->path_file);

            if ($content === null) {
                throw new RuntimeException(
                    'File Surat Keputusan tidak tersedia.'
                );
            }

            return $content;
        }

        $file = $this->assertSuratKeputusan(
            $suratKeputusan
        );

        if ($file->getTrashed()) {
            throw new RuntimeException(
                'Surat Keputusan berada di tempat sampah.'
            );
        }

        $response = $this->googleDriveService
            ->getDrive()
            ->files
            ->get($file->getId(), [
                'alt' => 'media',
            ]);

        $content = $response->getBody()->getContents();

        if (
            ! hash_equals(
                $suratKeputusan->checksum_sha256,
                hash('sha256', $content)
            )
        ) {
            throw new RuntimeException(
                'Checksum Surat Keputusan tidak sesuai.'
            );
        }

        return $content;
    }

    public function trashUploadedFile(
        string $fileId
    ): void {
        $file = $this->getFile($fileId);

        if ($file->getTrashed()) {
            return;
        }

        $this->googleDriveService
            ->getDrive()
            ->files
            ->update(
                $fileId,
                new DriveFile([
                    'trashed' => true,
                ]),
                [
                    'fields' => 'id,trashed',
                ]
            );
    }

    public function trash(
        SuratKeputusan $suratKeputusan
    ): void {
        if (! $suratKeputusan->hasStorageReference()) {
            throw new RuntimeException(
                'Referensi file Surat Keputusan tidak valid.'
            );
        }

        if ($suratKeputusan->isLocalStorage()) {
            if (
                $this->exists($suratKeputusan)
                && ! Storage::disk('public')
                    ->delete($suratKeputusan->path_file)
            ) {
                throw new RuntimeException(
                    'File lokal Surat Keputusan gagal dihapus.'
                );
            }

            return;
        }

        $file = $this->assertSuratKeputusan(
            $suratKeputusan
        );

        $this->trashUploadedFile($file->getId());
    }

    public function restoreTrashed(SuratKeputusan $record): void
    {
        $file = $this->assertSuratKeputusan($record);
        if ($file->getTrashed()) {
            $this->googleDriveService->getDrive()->files->update(
                $file->getId(),
                new DriveFile(['trashed' => false]),
                ['fields' => 'id,trashed']
            );
        }
    }
}
