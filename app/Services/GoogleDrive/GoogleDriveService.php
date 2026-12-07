<?php

namespace App\Services\GoogleDrive;

use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleDriveService
{
    private const FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    private const FILE_FIELDS = 'id,name,mimeType,parents,trashed,webViewLink,appProperties';

    private const CATEGORY_UUID_PROPERTY = 'sidokspi_category_uuid';

    private ?Drive $drive = null;

    public function __construct(
        private GoogleDriveClientService $clientService
    ) {}

    public function getDrive(): Drive
    {
        return $this->drive ??= new Drive(
            $this->clientService->getAuthenticatedClient()
        );
    }

    private function escapeQueryValue(string $value): string
    {
        return str_replace(
            ['\\', "'"],
            ['\\\\', "\\'"],
            $value
        );
    }

    private function validateCategoryUuid(string $categoryUuid): string
    {
        $categoryUuid = strtolower(trim($categoryUuid));

        if (! Str::isUuid($categoryUuid)) {
            throw new RuntimeException(
                'UUID kategori tidak valid.'
            );
        }

        return $categoryUuid;
    }

    private function findFiles(string $query): array
    {
        $files = [];
        $pageToken = null;

        do {
            $parameters = [
                'q' => $query,
                'spaces' => 'drive',
                'fields' => 'nextPageToken,incompleteSearch,files('
                    . self::FILE_FIELDS . ')',
                'pageSize' => 100,
            ];

            if ($pageToken !== null) {
                $parameters['pageToken'] = $pageToken;
            }

            $result = $this->getDrive()
                ->files
                ->listFiles($parameters);

            if ($result->getIncompleteSearch()) {
                throw new RuntimeException(
                    'Pencarian Google Drive tidak lengkap.'
                );
            }

            foreach ($result->getFiles() ?? [] as $file) {
                $files[] = $file;
            }

            $pageToken = $result->getNextPageToken();
        } while ($pageToken);

        return $files;
    }

    private function findUniqueFolder(
        string $query,
        string $errorMessage
    ): ?DriveFile {
        $folders = $this->findFiles($query);

        if (count($folders) > 1) {
            throw new RuntimeException($errorMessage);
        }

        return $folders[0] ?? null;
    }

    public function getFolder(string $folderId): DriveFile
    {
        if (blank($folderId)) {
            throw new RuntimeException(
                'Google Drive folder ID tidak boleh kosong.'
            );
        }

        $folder = $this->getDrive()->files->get(
            $folderId,
            [
                'fields' => self::FILE_FIELDS,
            ]
        );

        if ($folder->getMimeType() !== self::FOLDER_MIME_TYPE) {
            throw new RuntimeException(
                'Google Drive ID bukan merupakan folder.'
            );
        }

        if ($folder->getTrashed()) {
            throw new RuntimeException(
                'Folder Google Drive berada di tempat sampah.'
            );
        }

        return $folder;
    }

    public function createFolder(
        string $name,
        ?string $parentId = null,
        array $appProperties = []
    ): DriveFile {
        $name = trim($name);

        if ($name === '') {
            throw new RuntimeException(
                'Nama folder Google Drive tidak boleh kosong.'
            );
        }

        $parentId = $parentId ?: 'root';

        if ($parentId !== 'root') {
            $this->getFolder($parentId);
        }

        $metadata = [
            'name' => $name,
            'mimeType' => self::FOLDER_MIME_TYPE,
            'parents' => [$parentId],
        ];

        if ($appProperties !== []) {
            $metadata['appProperties'] = $appProperties;
        }

        return $this->getDrive()->files->create(
            new DriveFile($metadata),
            [
                'fields' => self::FILE_FIELDS,
            ]
        );
    }

    public function findRootFolder(): ?DriveFile
    {
        $query = "trashed = false"
            . " and mimeType = '" . self::FOLDER_MIME_TYPE . "'"
            . " and 'root' in parents"
            . " and appProperties has { key='sidokspi_app' and value='SIDOKSPI' }"
            . " and appProperties has { key='sidokspi_type' and value='root' }";

        return $this->findUniqueFolder(
            $query,
            'Ditemukan lebih dari satu root folder SIDOKSPI.'
        );
    }

    public function ensureRootFolder(): DriveFile
    {
        $folderId = config('google-drive.root_folder_id');

        if (filled($folderId)) {
            $folder = $this->getFolder($folderId);

            $properties = $folder->getAppProperties() ?? [];

            if (
                ($properties['sidokspi_app'] ?? null) !== 'SIDOKSPI'
                || ($properties['sidokspi_type'] ?? null) !== 'root'
            ) {
                throw new RuntimeException(
                    'Folder tidak terdaftar sebagai root folder SIDOKSPI.'
                );
            }

            $rootFolder = $this->findRootFolder();

            if (
                $rootFolder === null
                || $rootFolder->getId() !== $folder->getId()
            ) {
                throw new RuntimeException(
                    'Root folder SIDOKSPI tidak berada di lokasi yang sesuai.'
                );
            }

            return $folder;
        }

        $existingFolder = $this->findRootFolder();

        if ($existingFolder !== null) {
            return $existingFolder;
        }

        return $this->createFolder(
            config(
                'google-drive.root_folder_name',
                'SIDOKSPI - PDAM Tirta Pinang'
            ),
            null,
            [
                'sidokspi_type' => 'root',
                'sidokspi_app' => 'SIDOKSPI',
            ]
        );
    }

    public function findCategoryFolder(
        string $categoryUuid
    ): ?DriveFile {
        $categoryUuid = $this->escapeQueryValue(
            $this->validateCategoryUuid($categoryUuid)
        );

        $property = self::CATEGORY_UUID_PROPERTY;

        $query = "trashed = false"
            . " and mimeType = '" . self::FOLDER_MIME_TYPE . "'"
            . " and appProperties has { key='sidokspi_app' and value='SIDOKSPI' }"
            . " and appProperties has { key='sidokspi_type' and value='category' }"
            . " and appProperties has { key='{$property}' and value='{$categoryUuid}' }";

        return $this->findUniqueFolder(
            $query,
            'Ditemukan lebih dari satu folder untuk UUID kategori yang sama.'
        );
    }

    private function assertManagedCategoryFolder(
        string $folderId
    ): DriveFile {
        $folder = $this->getFolder($folderId);

        $properties = $folder->getAppProperties() ?? [];

        $categoryUuid = $properties[self::CATEGORY_UUID_PROPERTY] ?? null;

        if (
            ($properties['sidokspi_app'] ?? null) !== 'SIDOKSPI'
            || ($properties['sidokspi_type'] ?? null) !== 'category'
            || ! is_string($categoryUuid)
            || ! Str::isUuid($categoryUuid)
        ) {
            throw new RuntimeException(
                'Operasi hanya diperbolehkan pada folder kategori SIDOKSPI dengan UUID valid.'
            );
        }

        return $folder;
    }

    public function assertCategoryFolder(
        string $folderId,
        string $categoryUuid
    ): DriveFile {
        $categoryUuid = $this->validateCategoryUuid(
            $categoryUuid
        );

        $folder = $this->assertManagedCategoryFolder(
            $folderId
        );

        $properties = $folder->getAppProperties() ?? [];

        if (
            ($properties[self::CATEGORY_UUID_PROPERTY] ?? null)
            !== $categoryUuid
        ) {
            throw new RuntimeException(
                'Identitas folder Google Drive tidak sesuai dengan UUID kategori.'
            );
        }

        return $folder;
    }

    private function assertValidCategoryParent(
        string $parentId
    ): DriveFile {
        $root = $this->ensureRootFolder();

        if ($parentId === $root->getId()) {
            return $root;
        }

        $parent = $this->assertManagedCategoryFolder(
            $parentId
        );

        $parents = $parent->getParents() ?? [];

        if (
            count($parents) !== 1
            || ! in_array($root->getId(), $parents, true)
        ) {
            throw new RuntimeException(
                'Induk folder harus merupakan kategori utama SIDOKSPI.'
            );
        }

        return $parent;
    }

    public function createCategoryFolder(
        string $name,
        string $categoryUuid,
        string $parentId
    ): DriveFile {
        $categoryUuid = $this->validateCategoryUuid(
            $categoryUuid
        );

        $this->assertValidCategoryParent($parentId);

        if ($this->findCategoryFolder($categoryUuid) !== null) {
            throw new RuntimeException(
                'Folder dengan UUID kategori tersebut sudah tersedia.'
            );
        }

        return $this->createFolder(
            $name,
            $parentId,
            [
                'sidokspi_app' => 'SIDOKSPI',
                'sidokspi_type' => 'category',
                self::CATEGORY_UUID_PROPERTY => $categoryUuid,
            ]
        );
    }

    public function renameFolder(
        string $folderId,
        string $newName,
        string $categoryUuid
    ): DriveFile {
        $newName = trim($newName);

        if ($newName === '') {
            throw new RuntimeException(
                'Nama folder Google Drive tidak boleh kosong.'
            );
        }

        $folder = $this->assertCategoryFolder(
            $folderId,
            $categoryUuid
        );

        if ($folder->getName() === $newName) {
            return $folder;
        }

        return $this->getDrive()->files->update(
            $folderId,
            new DriveFile([
                'name' => $newName,
            ]),
            [
                'fields' => self::FILE_FIELDS,
            ]
        );
    }

    public function moveFolder(
        string $folderId,
        string $newParentId,
        string $categoryUuid
    ): DriveFile {
        $folder = $this->assertCategoryFolder(
            $folderId,
            $categoryUuid
        );

        if ($folderId === $newParentId) {
            throw new RuntimeException(
                'Folder tidak dapat dipindahkan ke dirinya sendiri.'
            );
        }

        $root = $this->ensureRootFolder();

        $this->assertValidCategoryParent($newParentId);

        if (
            $newParentId !== $root->getId()
            && $this->hasChildFolders($folderId)
        ) {
            throw new RuntimeException(
                'Folder yang memiliki subfolder tidak dapat dijadikan subkategori.'
            );
        }

        $currentParents = $folder->getParents() ?? [];

        if (
            count($currentParents) === 1
            && in_array($newParentId, $currentParents, true)
        ) {
            return $folder;
        }

        $parameters = [
            'fields' => self::FILE_FIELDS,
        ];

        if (! in_array($newParentId, $currentParents, true)) {
            $parameters['addParents'] = $newParentId;
        }

        $parentsToRemove = array_values(
            array_diff($currentParents, [$newParentId])
        );

        if ($parentsToRemove !== []) {
            $parameters['removeParents'] = implode(
                ',',
                $parentsToRemove
            );
        }

        return $this->getDrive()->files->update(
            $folderId,
            new DriveFile(),
            $parameters
        );
    }

    public function listFolderContents(
        string $folderId
    ): array {
        $this->getFolder($folderId);

        $folderId = $this->escapeQueryValue($folderId);

        return $this->findFiles(
            "trashed = false and '{$folderId}' in parents"
        );
    }

    public function hasChildFolders(string $folderId): bool
    {
        foreach ($this->listFolderContents($folderId) as $file) {
            if ($file->getMimeType() === self::FOLDER_MIME_TYPE) {
                return true;
            }
        }

        return false;
    }

    public function isFolderEmpty(string $folderId): bool
    {
        return $this->listFolderContents($folderId) === [];
    }

    public function trashFolder(
        string $folderId,
        string $categoryUuid
    ): DriveFile {
        $this->assertCategoryFolder(
            $folderId,
            $categoryUuid
        );

        if (! $this->isFolderEmpty($folderId)) {
            throw new RuntimeException(
                'Folder Google Drive tidak dapat dihapus karena masih memiliki isi.'
            );
        }

        return $this->getDrive()->files->update(
            $folderId,
            new DriveFile([
                'trashed' => true,
            ]),
            [
                'fields' => self::FILE_FIELDS,
            ]
        );
    }
}
