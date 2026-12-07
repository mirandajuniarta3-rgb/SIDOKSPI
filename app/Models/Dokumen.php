<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Dokumen extends Model
{
    use HasFactory;

    public const STORAGE_LOCAL = 'local';

    public const STORAGE_GOOGLE_DRIVE = 'google_drive';

    protected $table = 'dokumen';

    protected $attributes = [
        'storage_provider' => self::STORAGE_LOCAL,
    ];

    protected $fillable = [
        'kategori_id',
        'uploader_id',
        'bidang',
        'nomor_dokumen',
        'judul',
        'deskripsi',
        'tanggal_dokumen',
        'tahun',
        'tingkat_kerahasiaan',
        'nama_file',
        'path_file',
        'storage_provider',
        'google_drive_file_id',
        'mime_type',
        'checksum_sha256',
        'ukuran_kb',
        'archived_at',
        'retensi_tahun',
        'status',
    ];

    protected $casts = [
        'tanggal_dokumen' => 'date',
        'archived_at' => 'datetime',
        'tahun' => 'integer',
        'retensi_tahun' => 'integer',
        'ukuran_kb' => 'integer',
    ];

    public function kategori()
    {
        return $this->belongsTo(
            KategoriDokumen::class,
            'kategori_id'
        );
    }

    public function uploader()
    {
        return $this->belongsTo(
            User::class,
            'uploader_id'
        );
    }

    public function logAktivitas()
    {
        return $this->hasMany(
            LogAktivitas::class,
            'dokumen_id'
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
