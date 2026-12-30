<?php

namespace App\Services\GoogleDrive;

use App\Models\KategoriDokumen;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class GoogleDriveKategoriService
{
    private const LOCK_KEY = 'sidokspi:google-drive:kategori';

    private const LOCK_SECONDS = 300;

    private const LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private GoogleDriveService $googleDriveService
    ) {}

    public function ensureFolder(
        KategoriDokumen $kategori
    ): DriveFile {
        return $this->syncFolder($kategori);
    }

    public function syncFolder(
        KategoriDokumen $kategori
    ): DriveFile {
        if (! $kategori->exists || $kategori->isDirty()) {
            throw new RuntimeException(
                'Kategori harus tersimpan sebelum disinkronkan.'
            );
        }

        if (DB::transactionLevel() > 0) {
            throw new RuntimeException(
                'Sinkronisasi Google Drive tidak boleh dijalankan di dalam transaksi database.'
            );
        }

        $folder = Cache::lock(
            self::LOCK_KEY,
            self::LOCK_SECONDS
        )->block(
            self::LOCK_WAIT_SECONDS,
            function () use ($kategori) {
                $currentKategori = KategoriDokumen::query()
                    ->findOrFail($kategori->getKey());

                if (
                    $currentKategori->storage_uuid
                    !== $kategori->storage_uuid
                ) {
                    throw new RuntimeException(
                        'Identitas kategori telah berubah.'
                    );
                }

                return $this->syncKategoriFolder(
                    $currentKategori
                );
            }
        );

        $kategori->refresh();

        return $folder;
    }

    private function validateKategori(
        KategoriDokumen $kategori
    ): void {
        if (! $kategori->exists) {
            throw new RuntimeException(
                'Kategori belum tersimpan.'
            );
        }

        if (! $kategori->hasStorageIdentity()) {
            throw new RuntimeException(
                'Kategori tidak memiliki UUID penyimpanan yang valid.'
            );
        }

        if ($kategori->isKategoriUtama()) {
            return;
        }

        if (
            (string) $kategori->parent_id
            === (string) $kategori->getKey()
        ) {
            throw new RuntimeException(
                'Kategori tidak dapat menjadi induk dirinya sendiri.'
            );
        }

        $parent = $kategori->parent()->first();

        if ($parent === null) {
            throw new RuntimeException(
                'Kategori induk tidak ditemukan.'
            );
        }

        if (! $parent->isKategoriUtama()) {
            throw new RuntimeException(
                'Hierarki kategori hanya diperbolehkan sampai dua tingkat.'
            );
        }

        if ($kategori->hasSubkategori()) {
            throw new RuntimeException(
                'Subkategori tidak diperbolehkan memiliki kategori anak.'
            );
        }
    }

    private function resolveParentFolder(
        KategoriDokumen $kategori
    ): DriveFile {
        if ($kategori->isKategoriUtama()) {
            return $this->googleDriveService
                ->ensureRootFolder();
        }

        $parent = $kategori->parent()->firstOrFail();

        return $this->syncKategoriFolder($parent);
    }

    private function resolveExistingFolder(
        KategoriDokumen $kategori
    ): ?DriveFile {
        $categoryUuid = $kategori->storage_uuid;

        $existingFolder = $this->googleDriveService
            ->findCategoryFolder($categoryUuid);

        if (! $kategori->hasGoogleDriveFolder()) {
            if ($existingFolder === null) {
                return null;
            }

            return $this->googleDriveService
                ->assertCategoryFolder(
                    $existingFolder->getId(),
                    $categoryUuid
                );
        }

        $folder = $this->googleDriveService
            ->assertCategoryFolder(
                $kategori->google_drive_folder_id,
                $categoryUuid
            );

        if (
            $existingFolder !== null
            && $existingFolder->getId() !== $folder->getId()
        ) {
            throw new RuntimeException(
                'Referensi folder kategori tidak sesuai dengan hasil pencarian UUID.'
            );
        }

        return $folder;
    }

    private function syncKategoriFolder(
        KategoriDokumen $kategori
    ): DriveFile {
        $this->validateKategori($kategori);

        $categoryUuid = $kategori->storage_uuid;

        $folderName = $kategori->getGoogleDriveFolderName();

        $parentFolder = $this->resolveParentFolder(
            $kategori
        );

        $parentFolderId = $parentFolder->getId();

        if (blank($parentFolderId)) {
            throw new RuntimeException(
                'Google Drive folder ID induk tidak valid.'
            );
        }

        $folder = $this->resolveExistingFolder(
            $kategori
        );

        if ($folder === null) {
            $folder = $this->googleDriveService
                ->createCategoryFolder(
                    $folderName,
                    $categoryUuid,
                    $parentFolderId
                );
        }

        $folderId = $folder->getId();

        if (blank($folderId)) {
            throw new RuntimeException(
                'Google Drive tidak mengembalikan folder ID yang valid.'
            );
        }

        $folder = $this->googleDriveService
            ->assertCategoryFolder(
                $folderId,
                $categoryUuid
            );

        $parents = $folder->getParents() ?? [];

        if (
            count($parents) !== 1
            || ! in_array($parentFolderId, $parents, true)
        ) {
            $folder = $this->googleDriveService
                ->moveFolder(
                    $folderId,
                    $parentFolderId,
                    $categoryUuid
                );
        }

        if ($folder->getName() !== $folderName) {
            $folder = $this->googleDriveService
                ->renameFolder(
                    $folderId,
                    $folderName,
                    $categoryUuid
                );
        }

        $folder = $this->googleDriveService
            ->assertCategoryFolder(
                $folderId,
                $categoryUuid
            );

        if (
            $folder->getName() !== $folderName
            || ($folder->getParents() ?? []) !== [$parentFolderId]
        ) {
            throw new RuntimeException(
                'Hasil sinkronisasi folder Google Drive tidak sesuai.'
            );
        }

        $this->saveFolderReference(
            $kategori,
            $folderId
        );

        return $folder;
    }

    private function saveFolderReference(
        KategoriDokumen $kategori,
        string $folderId
    ): void {
        DB::transaction(function () use (
            $kategori,
            $folderId
        ) {
            $currentKategori = KategoriDokumen::query()
                ->lockForUpdate()
                ->findOrFail($kategori->getKey());

            foreach (
                [
                    'storage_uuid',
                    'parent_id',
                    'kode_kategori',
                    'nama_kategori',
                    'google_drive_folder_id',
                ] as $attribute
            ) {
                if (
                    $currentKategori->getAttribute($attribute)
                    !== $kategori->getAttribute($attribute)
                ) {
                    throw new RuntimeException(
                        'Data kategori berubah selama sinkronisasi. Sinkronisasi perlu dijalankan ulang.'
                    );
                }
            }

            $folderUsed = KategoriDokumen::query()
                ->where(
                    'google_drive_folder_id',
                    $folderId
                )
                ->where(
                    'id',
                    '!=',
                    $currentKategori->getKey()
                )
                ->exists();

            if ($folderUsed) {
                throw new RuntimeException(
                    'Folder Google Drive sudah digunakan oleh kategori lain.'
                );
            }

            if (
                $currentKategori->google_drive_folder_id
                !== $folderId
            ) {
                $currentKategori->google_drive_folder_id = $folderId;

                if (! $currentKategori->save()) {
                    throw new RuntimeException(
                        'Gagal menyimpan referensi folder Google Drive.'
                    );
                }
            }
        });
    }
}
