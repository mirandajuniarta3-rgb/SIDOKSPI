<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SuratKeputusan extends Model
{
    use HasFactory;

    public const STORAGE_LOCAL = 'local';

    public const STORAGE_GOOGLE_DRIVE = 'google_drive';

    public const STATUS_AKTIF = 'aktif';
    public const STATUS_ARSIP = 'arsip';

    public function isAktif(): bool
    {
        return $this->status === self::STATUS_AKTIF;
    }

    public function isArsip(): bool
    {
        return $this->status === self::STATUS_ARSIP;
    }

    public function canBeEdited(): bool
    {
        return $this->isAktif();
    }

    public function canBeDeleted(): bool
    {
        return $this->isAktif();
    }

    protected $table = 'surat_keputusan';

    protected $attributes = [
        'storage_provider' => self::STORAGE_LOCAL,
        'status' => self::STATUS_AKTIF,
    ];

    protected $fillable = [
        'kategori_id',
        'uploader_id',
        'nomor_sk',
        'judul',
        'tentang',
        'tanggal_penetapan',
        'tahun',
        'nama_file',
        'path_file',
        'storage_provider',
        'google_drive_file_id',
        'mime_type',
        'checksum_sha256',
        'ukuran_kb',
        'archived_at',
        'status',
    ];

    protected $casts = [
        'tanggal_penetapan' => 'date',
        'archived_at' => 'datetime',
        'tahun' => 'integer',
        'ukuran_kb' => 'integer',
    ];

    public function kategori(): BelongsTo
    {
        return $this->belongsTo(
            KategoriDokumen::class,
            'kategori_id'
        );
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'uploader_id'
        );
    }

    public function logAktivitas(): HasMany
    {
        return $this->hasMany(
            LogAktivitas::class,
            'sk_id'
        );
    }

    public function isLocalStorage(): bool
    {
        return $this->storage_provider === self::STORAGE_LOCAL;
    }

    public function isGoogleDriveStorage(): bool
    {
        return $this->storage_provider === self::STORAGE_GOOGLE_DRIVE;
    }

    public function hasStorageReference(): bool
    {
        return match ($this->storage_provider) {
            self::STORAGE_LOCAL => filled($this->path_file),
            self::STORAGE_GOOGLE_DRIVE => filled($this->google_drive_file_id),
            default => false,
        };
    }
}
