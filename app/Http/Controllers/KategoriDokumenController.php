<?php

namespace App\Http\Controllers;

use App\Models\KategoriDokumen;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class KategoriDokumenController extends Controller
{
    /**
     * Menampilkan kategori utama beserta subkategori.
     * Pagination dilakukan berdasarkan kategori utama,
     * sehingga subkategori tidak terpisah dari induknya.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));

        $sort = $request->input('sort', 'kode_kategori');
        $direction = $request->input('direction', 'asc');

        $allowedSorts = [
            'kode_kategori',
            'nama_kategori',
            'keterangan',
            'dokumen_count',
            'status',
            'created_at',
        ];

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'kode_kategori';
        }

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        $kategori = KategoriDokumen::query()
            ->whereNull('parent_id')
            ->with([
                'children' => function ($query) {
                    $query->withCount('dokumen')
                        ->orderBy('kode_kategori', 'asc')
                        ->orderBy('id', 'asc');
                },
            ])
            ->withCount('dokumen')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    // Pencarian pada kategori utama.
                    $q->where('kode_kategori', 'like', "%{$search}%")
                        ->orWhere('nama_kategori', 'like', "%{$search}%")
                        ->orWhere('keterangan', 'like', "%{$search}%")

                        // Pencarian pada subkategori.
                        ->orWhereHas('children', function ($child) use ($search) {
                            $child->where('kode_kategori', 'like', "%{$search}%")
                                ->orWhere('nama_kategori', 'like', "%{$search}%")
                                ->orWhere('keterangan', 'like', "%{$search}%");
                        });
                });
            })
            ->orderBy($sort, $direction)
            ->orderBy('id', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('kategori.index', compact(
            'kategori',
            'search',
            'sort',
            'direction'
        ));
    }

    /**
     * Form tambah kategori utama atau subkategori.
     */
    public function create(): View
    {
        $kategoriInduk = KategoriDokumen::whereNull('parent_id')
            ->orderBy('kode_kategori')
            ->get();

        return view('kategori.create', compact('kategoriInduk'));
    }

    /**
     * Menyimpan kategori utama atau subkategori.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'parent_id' => [
                'nullable',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'kode_kategori' => [
                'required',
                'string',
                'max:10',
                'unique:kategori_dokumen,kode_kategori',
            ],
            'nama_kategori' => [
                'required',
                'string',
                'max:100',
            ],
            'keterangan' => [
                'nullable',
                'string',
                'max:255',
            ],
            'status' => [
                'required',
                'in:aktif,nonaktif',
            ],
        ]);

        // Pastikan induk adalah kategori utama.
        if (!empty($validated['parent_id'])) {
            $parent = KategoriDokumen::findOrFail(
                $validated['parent_id']
            );

            if ($parent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Subkategori hanya boleh berada di bawah kategori utama.',
                ]);
            }
        }

        KategoriDokumen::create($validated);

        return redirect()
            ->route('kategori.index')
            ->with('success', 'Kategori dokumen berhasil ditambahkan.');
    }

    /**
     * Form edit kategori.
     */
    public function edit(KategoriDokumen $kategori): View
    {
        $kategoriInduk = KategoriDokumen::whereNull('parent_id')
            ->where('id', '!=', $kategori->id)
            ->orderBy('kode_kategori')
            ->get();

        return view('kategori.edit', compact(
            'kategori',
            'kategoriInduk'
        ));
    }

    /**
     * Memperbarui kategori.
     * Mendukung pembaruan penuh melalui form dan
     * pembaruan sebagian melalui AJAX.
     */
    public function update(
        Request $request,
        KategoriDokumen $kategori
    ): RedirectResponse|JsonResponse {

        $validated = $request->validate([
            'parent_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'kode_kategori' => [
                'sometimes',
                'required',
                'string',
                'max:10',
                Rule::unique('kategori_dokumen', 'kode_kategori')
                    ->ignore($kategori->id),
            ],
            'nama_kategori' => [
                'sometimes',
                'required',
                'string',
                'max:100',
            ],
            'keterangan' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'status' => [
                'sometimes',
                'required',
                'in:aktif,nonaktif',
            ],
        ]);

        /*
         * Periksa parent_id hanya jika dikirim oleh form.
         * Ini mencegah AJAX yang hanya mengubah nama/kode/status
         * tanpa sengaja mengosongkan parent_id.
         */
        if (array_key_exists('parent_id', $validated)) {
            $parentId = $validated['parent_id'];

            if ($parentId !== null) {
                // Tidak boleh menjadi induk bagi dirinya sendiri.
                if ((int) $parentId === (int) $kategori->id) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Kategori tidak dapat menjadi induk bagi dirinya sendiri.',
                    ]);
                }

                $parent = KategoriDokumen::findOrFail($parentId);

                // Induk harus merupakan kategori utama.
                if ($parent->parent_id !== null) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Induk harus merupakan kategori utama.',
                    ]);
                }

                // Kategori yang memiliki anak tidak boleh
                // dipindahkan menjadi subkategori.
                if ($kategori->children()->exists()) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Kategori utama yang memiliki subkategori tidak dapat dipindahkan menjadi subkategori.',
                    ]);
                }
            }
        }

        $kategori->update($validated);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kategori dokumen berhasil diperbarui.',
                'kategori' => $kategori->fresh()->loadCount('dokumen'),
            ]);
        }

        return redirect()
            ->route('kategori.index')
            ->with('success', 'Kategori dokumen berhasil diperbarui.');
    }

    /**
     * Menghapus kategori.
     */
    public function destroy(
        KategoriDokumen $kategori
    ): RedirectResponse|JsonResponse {

        // Kategori tidak boleh dihapus jika masih memiliki dokumen.
        if ($kategori->dokumen()->exists()) {
            $message = 'Kategori tidak dapat dihapus karena masih digunakan oleh dokumen.';

            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 422);
            }

            return redirect()
                ->route('kategori.index')
                ->with('error', $message);
        }

        // Kategori utama tidak boleh dihapus jika masih
        // mempunyai subkategori.
        if ($kategori->children()->exists()) {
            $message = 'Kategori tidak dapat dihapus karena masih memiliki subkategori.';

            if (request()->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 422);
            }

            return redirect()
                ->route('kategori.index')
                ->with('error', $message);
        }

        $kategori->delete();

        if (request()->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kategori dokumen berhasil dihapus.',
            ]);
        }

        return redirect()
            ->route('kategori.index')
            ->with('success', 'Kategori dokumen berhasil dihapus.');
    }
}
