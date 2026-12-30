<?php

namespace App\Http\Controllers;

use App\Models\Dokumen;
use App\Models\SuratKeputusan;
use App\Models\KategoriDokumen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FileExplorerController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'jenis' => ['nullable', Rule::in(['dokumen', 'sk'])],
            'kategori' => ['nullable', 'integer', 'exists:kategori_dokumen,id'],
            'subkategori' => ['nullable', 'integer', 'exists:kategori_dokumen,id'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:9999'],
            'status' => ['nullable', Rule::in(['aktif'])],
            'sort' => ['nullable', Rule::in(['nomor', 'judul', 'jenis', 'tahun', 'status', 'tanggal', 'nama_file'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $kategori = KategoriDokumen::whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->orderBy('nama_kategori')])
            ->orderBy('nama_kategori')
            ->get();

        $parent = $kategori->firstWhere('id', $filters['kategori'] ?? null);

        abort_if(!empty($filters['kategori']) && !$parent, 404);

        $child = null;

        if ($parent && !empty($filters['subkategori'])) {
            $child = $parent->children->firstWhere(
                'id',
                (int) $filters['subkategori']
            );

            abort_if(!$child, 404);
        }

        $ids = $child
            ? [$child->id]
            : ($parent
                ? $parent->children->pluck('id')->push($parent->id)->all()
                : null);

        $documents = Dokumen::query()
            ->selectRaw("
                id,
                kategori_id,
                nomor_dokumen as nomor,
                deskripsi as keterangan,
                judul,
                nama_file,
                tahun,
                status,
                tanggal_dokumen as tanggal,
                'dokumen' as jenis
            ")
            ->where('status', 'aktif');

        $decisions = SuratKeputusan::query()
            ->selectRaw("
                id,
                kategori_id,
                nomor_sk as nomor,
                tentang as keterangan,
                judul,
                nama_file,
                tahun,
                status,
                tanggal_penetapan as tanggal,
                'sk' as jenis
            ")
            ->where('status', 'aktif');

        $union = $documents->toBase()->unionAll($decisions->toBase());

        $query = DB::query()->fromSub($union, 'berkas');

        $years = (clone $query)
            ->select('tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun');

        if ($ids !== null) {
            $query->whereIn('kategori_id', $ids);
        }

        foreach (['jenis', 'tahun', 'status'] as $field) {
            if (!empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $keyword = trim($filters['search'] ?? '');
        $isSearching = $keyword !== '';

        if ($isSearching) {
            $search = '%' . $keyword . '%';

            $query->where(function ($q) use ($search) {
                $q->where('nomor', 'like', $search)
                    ->orWhere('judul', 'like', $search)
                    ->orWhere('nama_file', 'like', $search)
                    ->orWhere('keterangan', 'like', $search);
            });
        }

        $sort = $filters['sort'] ?? 'tanggal';
        $direction = $filters['direction'] ?? 'desc';

        $showFolders = $child === null
            && ($parent === null || $parent->children->isNotEmpty());

        $showFiles = !$showFolders || $isSearching || collect($filters)->only(['jenis', 'tahun', 'status'])->filter()->isNotEmpty();

        $files = $showFiles
            ? (clone $query)
                ->orderBy($sort, $direction)
                ->orderBy('jenis')
                ->orderBy('id')
                ->paginate(15)
                ->withQueryString()
            : null;

        $folders = $parent ? $parent->children : $kategori;

        if (
            $showFolders &&
            ($isSearching || collect($filters)->only(['jenis', 'tahun', 'status'])->filter()->isNotEmpty())
        ) {
            $matchedIds = (clone $query)
                ->distinct()
                ->pluck('kategori_id');

            $folders = $folders->filter(
                fn ($folder) =>
                    $matchedIds->contains($folder->id) ||
                    (
                        !$parent &&
                        $folder->children->contains(
                            fn ($item) => $matchedIds->contains($item->id)
                        )
                    )
            );
        }

        $categories = KategoriDokumen::with('parent')
            ->get()
            ->keyBy('id');

        return view('file-explorer.index', compact(
            'kategori',
            'parent',
            'child',
            'files',
            'categories',
            'years',
            'sort',
            'direction',
            'showFiles',
            'showFolders',
            'isSearching',
            'folders'
        ));
    }
}
