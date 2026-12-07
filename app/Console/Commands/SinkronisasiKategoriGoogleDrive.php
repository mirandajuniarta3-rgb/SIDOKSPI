<?php

namespace App\Console\Commands;

use App\Models\KategoriDokumen;
use App\Services\GoogleDrive\GoogleDriveKategoriService;
use App\Services\GoogleDrive\GoogleDriveService;
use Google\Service\Drive\DriveFile;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class SinkronisasiKategoriGoogleDrive extends Command
{
    protected $signature = 'google-drive:sync-kategori
        {--dry-run : Periksa kondisi tanpa mengubah database dan Google Drive}
        {--kategori= : Sinkronkan kategori berdasarkan ID}';

    protected $description = 'Sinkronisasi kategori dan subkategori dokumen dengan Google Drive';

    private array $inspectionCache = [];

    public function handle(
        GoogleDriveService $drive,
        GoogleDriveKategoriService $kategoriService
    ): int {
        $this->inspectionCache = [];

        $dryRun = (bool) $this->option('dry-run');
        $kategoriId = $this->option('kategori');

        $this->info('SIDOKSPI - Sinkronisasi Kategori Google Drive');

        $this->line(
            'Mode: ' . ($dryRun ? 'DRY RUN' : 'SINKRONISASI')
        );

        $this->newLine();

        if (
            $kategoriId !== null
            && (
                ! ctype_digit((string) $kategoriId)
                || (int) $kategoriId < 1
            )
        ) {
            $this->error('ID kategori tidak valid.');

            return self::FAILURE;
        }

        $query = KategoriDokumen::query()
            ->orderByRaw(
                'CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END'
            )
            ->orderBy('id');

        if ($kategoriId !== null) {
            $query->whereKey($kategoriId);
        }

        $categories = $query->get();

        if ($categories->isEmpty()) {
            if ($kategoriId !== null) {
                $this->error('Kategori tidak ditemukan.');

                return self::FAILURE;
            }

            $this->info('Tidak ada kategori untuk disinkronkan.');

            return self::SUCCESS;
        }

        try {
            $root = $this->inspectRootFolder($drive);
        } catch (Throwable $e) {
            report($e);

            $this->error(
                'Validasi root folder Google Drive gagal.'
            );

            return self::FAILURE;
        }

        if ($root === null) {
            $this->error(
                'Root folder SIDOKSPI belum tersedia. Siapkan root folder terlebih dahulu.'
            );

            return self::FAILURE;
        }

        $this->info('Root folder Google Drive valid.');
        $this->line('Total kategori: ' . $categories->count());

        if ($kategoriId !== null) {
            $this->line(
                'Kategori induk dapat ikut diperiksa atau disinkronkan jika diperlukan.'
            );
        }

        $this->newLine();

        $rows = [];
        $success = 0;
        $failed = 0;
        $needsAction = 0;

        foreach ($categories as $kategori) {
            try {
                if ($dryRun) {
                    $result = $this->inspectCategory(
                        $kategori,
                        $drive,
                        $root
                    );

                    $actions = $result['actions'];

                    if ($actions === []) {
                        $status = 'SESUAI';
                        $detail = 'Folder dan referensi sudah sesuai';
                    } else {
                        $status = 'PERLU TINDAKAN';
                        $detail = implode('; ', $actions);

                        $needsAction++;
                    }
                } else {
                    $folder = $kategoriService->syncFolder(
                        $kategori
                    );

                    $status = 'BERHASIL';
                    $detail = $folder->getName();
                }

                $success++;
            } catch (Throwable $e) {
                report($e);

                $status = 'GAGAL';

                $detail = $e instanceof RuntimeException
                    && ! $e instanceof \Google\Service\Exception
                    ? $e->getMessage()
                    : 'Operasi gagal. Periksa log aplikasi.';

                $failed++;
            }

            $rows[] = [
                $kategori->id,
                $kategori->kode_kategori,
                $kategori->isKategoriUtama()
                    ? 'Kategori utama'
                    : 'Subkategori',
                $status,
                $detail,
            ];
        }

        $this->table(
            [
                'ID',
                'Kode',
                'Tipe',
                'Status',
                'Keterangan',
            ],
            $rows
        );

        $this->newLine();

        $this->info('Ringkasan');

        $this->line(
            'Total kategori : ' . $categories->count()
        );

        $this->line(
            ($dryRun ? 'Diperiksa      : ' : 'Berhasil       : ')
                . $success
        );

        if ($dryRun) {
            $this->line(
                'Sudah sesuai   : ' . ($success - $needsAction)
            );

            $this->line(
                'Perlu tindakan : ' . $needsAction
            );
        }

        $this->line('Gagal          : ' . $failed);

        if ($dryRun) {
            $this->newLine();

            $this->info(
                'Dry run selesai. Tidak ada perubahan database maupun folder Google Drive.'
            );
        }

        if ($failed > 0) {
            $this->warn(
                'Terdapat kategori yang gagal diproses.'
            );

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function inspectRootFolder(
        GoogleDriveService $drive
    ): ?DriveFile {
        $root = $drive->findRootFolder();

        $configuredId = config(
            'google-drive.root_folder_id'
        );

        if (filled($configuredId)) {
            if (
                $root === null
                || $root->getId() !== $configuredId
            ) {
                throw new RuntimeException(
                    'Root folder tidak sesuai dengan konfigurasi.'
                );
            }

            $folder = $drive->getFolder($configuredId);

            $properties = $folder->getAppProperties() ?? [];

            if (
                ($properties['sidokspi_app'] ?? null) !== 'SIDOKSPI'
                || ($properties['sidokspi_type'] ?? null) !== 'root'
            ) {
                throw new RuntimeException(
                    'Identitas root folder SIDOKSPI tidak valid.'
                );
            }

            return $folder;
        }

        return $root;
    }

    private function validateCategory(
        KategoriDokumen $kategori
    ): void {
        if (! $kategori->hasStorageIdentity()) {
            throw new RuntimeException(
                'UUID penyimpanan kategori tidak valid.'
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
                'Hierarki kategori melebihi dua tingkat.'
            );
        }

        if ($kategori->hasSubkategori()) {
            throw new RuntimeException(
                'Subkategori tidak boleh memiliki kategori anak.'
            );
        }
    }

    private function inspectCategory(
        KategoriDokumen $kategori,
        GoogleDriveService $drive,
        DriveFile $root
    ): array {
        $uuid = $kategori->storage_uuid;

        if (isset($this->inspectionCache[$uuid])) {
            return $this->inspectionCache[$uuid];
        }

        $this->validateCategory($kategori);

        $actions = [];
        $expectedParentId = $root->getId();

        if ($kategori->isSubkategori()) {
            $parent = $kategori->parent()->firstOrFail();

            $parentResult = $this->inspectCategory(
                $parent,
                $drive,
                $root
            );

            $expectedParentId = $parentResult['folder_id'];

            if ($parentResult['actions'] !== []) {
                $actions[] = 'Sinkronkan kategori induk terlebih dahulu';
            }
        }

        $foundFolder = $drive->findCategoryFolder($uuid);

        $folder = null;

        if ($kategori->hasGoogleDriveFolder()) {
            $folder = $drive->assertCategoryFolder(
                $kategori->google_drive_folder_id,
                $uuid
            );

            if (
                $foundFolder !== null
                && $foundFolder->getId() !== $folder->getId()
            ) {
                throw new RuntimeException(
                    'Referensi folder tidak sesuai dengan hasil pencarian UUID.'
                );
            }
        } elseif ($foundFolder !== null) {
            $folder = $drive->assertCategoryFolder(
                $foundFolder->getId(),
                $uuid
            );

            $actions[] = 'Pulihkan referensi folder';
        }

        if ($folder === null) {
            $actions[] = 'Buat folder baru';

            return $this->inspectionCache[$uuid] = [
                'folder_id' => null,
                'actions' => $actions,
            ];
        }

        $folderId = $folder->getId();

        if (blank($folderId)) {
            throw new RuntimeException(
                'Google Drive folder ID tidak valid.'
            );
        }

        $folderUsed = KategoriDokumen::query()
            ->where('google_drive_folder_id', $folderId)
            ->where('id', '!=', $kategori->getKey())
            ->exists();

        if ($folderUsed) {
            throw new RuntimeException(
                'Folder sudah digunakan oleh kategori lain.'
            );
        }

        if (
            $folder->getName()
            !== $kategori->getGoogleDriveFolderName()
        ) {
            $actions[] = 'Perbarui nama folder';
        }

        if (
            $expectedParentId === null
            || ($folder->getParents() ?? []) !== [$expectedParentId]
        ) {
            if (
                $kategori->isSubkategori()
                && $drive->hasChildFolders($folderId)
            ) {
                throw new RuntimeException(
                    'Folder yang memiliki subfolder tidak dapat dijadikan subkategori.'
                );
            }

            $actions[] = 'Perbaiki posisi folder';
        }

        return $this->inspectionCache[$uuid] = [
            'folder_id' => $folderId,
            'actions' => $actions,
        ];
    }
}
