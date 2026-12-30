<?php

namespace App\Http\Controllers;

use App\Models\KategoriDokumen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use App\Services\GoogleDrive\GoogleDriveKategoriService;
use App\Services\GoogleDrive\GoogleDriveService;
use Throwable;

class KategoriDokumenController extends Controller
{

    public function __construct(
        private GoogleDriveKategoriService $googleDriveKategoriService,
        private GoogleDriveService $googleDriveService
    ) {}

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
                    $query->withBerkasCount()
                        ->orderBy('kode_kategori', 'asc')
                        ->orderBy('id', 'asc');
                },
            ])
            ->withBerkasCount()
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
            ->orderBy($sort === 'dokumen_count' ? 'berkas_count' : $sort, $direction)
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

        $kategori = KategoriDokumen::create($validated);

        try {
            $this->googleDriveKategoriService->syncFolder($kategori);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('kategori.index')
                ->with(
                    'warning',
                    'Kategori tersimpan, tetapi sinkronisasi Google Drive gagal. Jalankan sinkronisasi ulang untuk kategori ID ' . $kategori->id . '.'
                );
        }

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

        try {
            $this->googleDriveKategoriService->syncFolder($kategori);
        } catch (Throwable $exception) {
            report($exception);

            $message = 'Perubahan kategori tersimpan, tetapi sinkronisasi Google Drive gagal.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'kategori' => $kategori->fresh()->loadCount('dokumen'),
                ], 503);
            }

            return redirect()
                ->route('kategori.index')
                ->with('warning', $message);
        }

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

        return DB::transaction(function () use ($kategori) {
            $kategori = KategoriDokumen::query()->lockForUpdate()->findOrFail($kategori->id);

            // Kategori tidak boleh dihapus jika masih memiliki dokumen.
            if ($kategori->hasStoredDocuments()) {
                $message = 'Kategori tidak dapat dihapus karena masih digunakan oleh dokumen atau SK.';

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

            try {
                $folder = $this->googleDriveService
                    ->findCategoryFolder($kategori->storage_uuid);

                if ($kategori->hasGoogleDriveFolder()) {
                    $referencedFolder = $this->googleDriveService
                        ->assertCategoryFolder(
                            $kategori->google_drive_folder_id,
                            $kategori->storage_uuid
                        );

                    if (
                        $folder !== null
                        && $folder->getId() !== $referencedFolder->getId()
                    ) {
                        throw new \RuntimeException(
                            'Referensi folder kategori tidak sesuai.'
                        );
                    }

                    $folder = $referencedFolder;
                }

                if ($folder !== null) {
                    $this->googleDriveService->trashFolder(
                        $folder->getId(),
                        $kategori->storage_uuid
                    );
                }
            } catch (Throwable $exception) {
                report($exception);

                $message = 'Kategori gagal dihapus. Periksa kondisi folder Google Drive.';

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
        });
    }
}
