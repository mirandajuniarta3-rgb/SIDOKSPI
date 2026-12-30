<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class KategoriDokumen extends Model
{
    use HasFactory;

    protected $table = 'kategori_dokumen';

    protected $attributes = [
        'status' => 'aktif',
    ];

    protected $fillable = [
        'parent_id',
        'kode_kategori',
        'nama_kategori',
        'keterangan',
        'status',
        'google_drive_folder_id',
    ];

    protected static function booted(): void
    {
        static::creating(function (KategoriDokumen $kategori) {
            $kategori->storage_uuid = (string) Str::uuid();
        });

        static::updating(function (KategoriDokumen $kategori) {
            if ($kategori->isDirty('storage_uuid')) {
                throw new LogicException(
                    'Identitas penyimpanan kategori tidak dapat diubah.'
                );
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(
            KategoriDokumen::class,
            'parent_id'
        );
    }

    public function children(): HasMany
    {
        return $this->hasMany(
            KategoriDokumen::class,
            'parent_id'
        );
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(
            Dokumen::class,
            'kategori_id'
        );
    }

    public function suratKeputusan(): HasMany
    {
        return $this->hasMany(
            SuratKeputusan::class,
            'kategori_id'
        );
    }

    public function scopeWithBerkasCount(Builder $query): Builder
    {
        $count = function (string $table) {
            return DB::table($table)
                ->selectRaw('COUNT(*)')
                ->where(function ($files) use ($table) {
                    $files->whereColumn($table . '.kategori_id', 'kategori_dokumen.id')
                        ->orWhereIn($table . '.kategori_id', function ($children) {
                            $children->select('sub.id')
                                ->from('kategori_dokumen as sub')
                                ->whereColumn('sub.parent_id', 'kategori_dokumen.id');
                        });
                });
        };

        $dokumen = $count((new Dokumen())->getTable());
        $sk = $count((new SuratKeputusan())->getTable());

        return $query->select('kategori_dokumen.*')->selectRaw(
            '(' . $dokumen->toSql() . ') + (' . $sk->toSql() . ') as berkas_count',
            array_merge($dokumen->getBindings(), $sk->getBindings())
        );
    }

    public function isKategoriUtama(): bool
    {
        return $this->parent_id === null;
    }

    public function isSubkategori(): bool
    {
        return $this->parent_id !== null;
    }

    public function isActive(): bool
    {
        return $this->status === 'aktif';
    }

    public function hasSubkategori(): bool
    {
        return $this->exists
            && $this->children()->exists();
    }

    public function hasStorageIdentity(): bool
    {
        return filled($this->storage_uuid)
            && Str::isUuid($this->storage_uuid);
    }

    public function hasGoogleDriveFolder(): bool
    {
        return filled($this->google_drive_folder_id);
    }

    public function hasStoredDocuments(): bool
    {
        return $this->exists
            && (
                $this->dokumen()->exists()
                || $this->suratKeputusan()->exists()
            );
    }

    public function canReceiveDocuments(): bool
    {
        if (! $this->exists || ! $this->isActive()) {
            return false;
        }

        if ($this->hasSubkategori()) {
            return false;
        }

        if ($this->isKategoriUtama()) {
            return true;
        }

        return $this->parent()
            ->whereNull('parent_id')
            ->where('status', 'aktif')
            ->exists();
    }

    public function getGoogleDriveFolderName(): string
    {
        return sprintf(
            '[%s] %s',
            trim($this->kode_kategori),
            trim($this->nama_kategori)
        );
    }
}
