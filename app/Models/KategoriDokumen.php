<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KategoriDokumen extends Model
{
    use HasFactory;

    protected $table = 'kategori_dokumen';

    protected $fillable = [
        'parent_id',
        'kode_kategori',
        'nama_kategori',
        'keterangan',
        'status',
    ];

    /**
     * Relasi kategori induk.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(
            KategoriDokumen::class,
            'parent_id'
        );
    }

    /**
     * Relasi subkategori.
     */
    public function children(): HasMany
    {
        return $this->hasMany(
            KategoriDokumen::class,
            'parent_id'
        );
    }

    /**
     * Relasi dokumen.
     */
    public function dokumen(): HasMany
    {
        return $this->hasMany(
            Dokumen::class,
            'kategori_id'
        );
    }
}
