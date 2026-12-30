<?php

namespace App\Services\GoogleDrive;

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GoogleDriveDokumenService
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
                'Kategori tidak dapat menerima dokumen.'
            );
        }

        $folder = $this->kategoriService->ensureFolder($kategori);

        $path = $file->getRealPath();

        $content = file_get_contents($path);
        $checksum = hash_file('sha256', $path);
        $mimeType = $file->getMimeType()
            ?: 'application/octet-stream';

        if ($content === false || $checksum === false) {
            throw new RuntimeException(
                'Berkas unggahan gagal dibaca.'
            );
        }

        $metadata = new DriveFile([
            'name' => $name,
            'parents' => [$folder->getId()],
            'appProperties' => [
                'sidokspi_app' => 'SIDOKSPI',
                'sidokspi_type' => 'document',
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
                'Google Drive tidak mengembalikan ID dokumen.'
            );
        }

        return [
            'storage_provider' => Dokumen::STORAGE_GOOGLE_DRIVE,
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
                'ID dokumen Google Drive tidak valid.'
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
            || ($properties['sidokspi_type'] ?? null) !== 'document'
        ) {
            throw new RuntimeException(
                'File bukan dokumen SIDOKSPI.'
            );
        }

        return $file;
    }

    public function assertDocument(Dokumen $dokumen): DriveFile
    {
        if (
            ! $dokumen->isGoogleDriveStorage()
            || ! $dokumen->hasStorageReference()
        ) {
            throw new RuntimeException(
                'Referensi penyimpanan dokumen tidak valid.'
            );
        }

        $file = $this->getFile(
            $dokumen->google_drive_file_id
        );

        $properties = $file->getAppProperties() ?? [];

        if (
            ($properties['sidokspi_category_uuid'] ?? null)
            !== $dokumen->kategori?->storage_uuid
            || ($properties['sidokspi_checksum'] ?? null)
            !== $dokumen->checksum_sha256
        ) {
            throw new RuntimeException(
                'Identitas dokumen Google Drive tidak sesuai.'
            );
        }

        return $file;
    }

    public function exists(Dokumen $dokumen): bool
    {
        if (! $dokumen->hasStorageReference()) {
            return false;
        }

        if ($dokumen->isLocalStorage()) {
            return Storage::disk('local')
                ->exists($dokumen->path_file);
        }

        try {
            return ! $this->assertDocument($dokumen)->getTrashed();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function read(Dokumen $dokumen): string
    {
        if ($dokumen->isLocalStorage()) {
            $content = Storage::disk('local')
                ->get($dokumen->path_file);

            if ($content === null) {
                throw new RuntimeException(
                    'File dokumen tidak tersedia.'
                );
            }

            return $content;
        }

        $file = $this->assertDocument($dokumen);

        if ($file->getTrashed()) {
            throw new RuntimeException(
                'Dokumen berada di tempat sampah.'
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
            filled($dokumen->checksum_sha256)
            && ! hash_equals(
                $dokumen->checksum_sha256,
                hash('sha256', $content)
            )
        ) {
            throw new RuntimeException(
                'Checksum dokumen tidak sesuai.'
            );
        }

        return $content;
    }

    public function trashUploadedFile(string $fileId): void
    {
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

    public function trash(Dokumen $dokumen): void
    {
        if ($dokumen->isLocalStorage()) {
            if (
                $this->exists($dokumen)
                && ! Storage::disk('local')
                    ->delete($dokumen->path_file)
            ) {
                throw new RuntimeException(
                    'File lokal gagal dihapus.'
                );
            }

            return;
        }

        $file = $this->assertDocument($dokumen);

        $this->trashUploadedFile($file->getId());
    }

    public function restoreTrashed(Dokumen $record): void
    {
        $file = $this->assertDocument($record);
        if ($file->getTrashed()) {
            $this->googleDriveService->getDrive()->files->update(
                $file->getId(),
                new DriveFile(['trashed' => false]),
                ['fields' => 'id,trashed']
            );
        }
    }
}
