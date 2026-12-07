<?php

namespace App\Http\Controllers;

use App\Models\Dokumen;
use App\Models\KategoriDokumen;
use App\Models\LogAktivitas;
use App\Exports\DokumenExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;
use App\Services\GoogleDrive\GoogleDriveDokumenService;
use Illuminate\Validation\ValidationException;

class DokumenController extends Controller
{
    public function __construct(
        private GoogleDriveDokumenService $documentStorage
    ) {}

    private function authorizeDokumen(Request $request): void
    {
        abort_unless(
            in_array($request->user()->role, ['admin', 'staf_spi'], true),
            403
        );
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403);
    }

    private function queryDokumen(array $filters): Builder
    {
        $search = trim($filters['search'] ?? '');

        return Dokumen::query()
            ->with(['kategori', 'uploader'])
            ->when($search !== '', fn(Builder $query) => $query->where(
                fn(Builder $query) => $query
                    ->where('judul', 'like', "%{$search}%")
                    ->orWhere('nomor_dokumen', 'like', "%{$search}%")
                    ->orWhereHas('uploader', fn(Builder $uploader) => $uploader
                        ->where('nama_lengkap', 'like', "%{$search}%"))
            ))
            ->when(
                isset($filters['kategori']),
                fn(Builder $query) => $query->where(
                    'kategori_id',
                    $filters['kategori']
                )
            )
            ->when(
                isset($filters['tahun']),
                fn(Builder $query) => $query->where(
                    'tahun',
                    $filters['tahun']
                )
            )
            ->when(
                isset($filters['status']),
                fn(Builder $query) => $query->where(
                    'status',
                    $filters['status']
                )
            )
            ->latest('created_at');
    }

    private function queryArsipDokumen(array $filters): Builder
    {
        $search = trim($filters['search'] ?? '');

        return Dokumen::query()
            ->with(['kategori', 'uploader'])
            ->where('status', 'arsip')
            ->when($search !== '', fn(Builder $query) => $query->where(
                fn(Builder $query) => $query
                    ->where('judul', 'like', "%{$search}%")
                    ->orWhere('nomor_dokumen', 'like', "%{$search}%")
                    ->orWhereHas('uploader', fn(Builder $uploader) => $uploader
                        ->where('nama_lengkap', 'like', "%{$search}%"))
            ))
            ->when(
                isset($filters['kategori']),
                fn(Builder $query) => $query->where(
                    'kategori_id',
                    $filters['kategori']
                )
            )
            ->when(
                isset($filters['tahun']),
                fn(Builder $query) => $query->where(
                    'tahun',
                    $filters['tahun']
                )
            )
            ->orderByDesc('archived_at')
            ->orderByDesc('created_at');
    }

    private function validateArsipFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'kategori' => [
                'nullable',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'tahun' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorizeDokumen($request);

        return view('dokumen.daftar_dokumen.create', [
            'kategori' => KategoriDokumen::query()
                ->whereNull('parent_id')
                ->where('status', 'aktif')
                ->with(['children' => fn($query) => $query->orderBy('nama_kategori')])
                ->orderBy('nama_kategori')
                ->get(),
            'tahunAnggaran' => range(
                now()->year + 1,
                now()->year - 10
            ),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeDokumen($request);

        $validated = $request->validate([
            'nomor_dokumen' => [
                'required',
                'string',
                'max:100',
                'unique:dokumen,nomor_dokumen',
            ],
            'judul' => ['required', 'string', 'max:255'],
            'kategori_id' => [
                'required',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'tahun' => [
                'required',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
            'tanggal_dokumen' => ['required', 'date'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
            'file' => [
                'required',
                'file',
                'mimes:pdf,docx,xlsx',
                'max:20480',
            ],
        ], [
            'file.required' => 'Pilih berkas yang akan diunggah.',
            'file.mimes' => 'Format berkas harus PDF, DOCX, atau XLSX.',
            'file.max' => 'Ukuran berkas maksimal 20 MB.',
        ]);

        $kategori = KategoriDokumen::findOrFail(
            $validated['kategori_id']
        );

        if (! $kategori->canReceiveDocuments()) {
            throw ValidationException::withMessages([
                'kategori_id' => 'Pilih kategori aktif yang tidak memiliki subkategori.',
            ]);
        }

        $file = $validated['file'];

        $originalName = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            '',
            basename(str_replace(
                '\\',
                '/',
                $file->getClientOriginalName()
            ))
        );

        $originalName = Str::limit(
            $originalName ?: 'dokumen.' . $file->extension(),
            255,
            ''
        );

        $storage = null;

        try {
            $storage = $this->documentStorage->upload(
                $kategori,
                $file,
                $originalName
            );

            DB::transaction(function () use (
                $validated,
                $request,
                $storage,
                $originalName
            ): void {
                $kategori = KategoriDokumen::query()
                    ->lockForUpdate()
                    ->findOrFail($validated['kategori_id']);

                if (! $kategori->canReceiveDocuments()) {
                    throw new \RuntimeException(
                        'Kategori tidak lagi dapat menerima dokumen.'
                    );
                }

                $dokumen = Dokumen::create(array_merge([
                    'kategori_id' => $kategori->id,
                    'uploader_id' => $request->user()->id,
                    'bidang' => $request->user()->bidang,
                    'nomor_dokumen' => $validated['nomor_dokumen'],
                    'judul' => $validated['judul'],
                    'deskripsi' => $validated['deskripsi'] ?? null,
                    'tanggal_dokumen' => $validated['tanggal_dokumen'],
                    'tahun' => $validated['tahun'],
                    'tingkat_kerahasiaan' => 'terbatas',
                    'nama_file' => $originalName,
                    'status' => 'draft',
                ], $storage));

                LogAktivitas::create([
                    'user_id' => $request->user()->id,
                    'dokumen_id' => $dokumen->id,
                    'aksi' => 'unggah_dokumen',
                    'ip_address' => $request->ip(),
                ]);
            });
        } catch (Throwable $exception) {
            report($exception);

            if (filled($storage['google_drive_file_id'] ?? null)) {
                try {
                    $this->documentStorage->trashUploadedFile(
                        $storage['google_drive_file_id']
                    );
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            return back()
                ->withInput()
                ->withErrors([
                    'file' => 'Dokumen gagal disimpan ke Google Drive. Silakan coba kembali.',
                ]);
        }

        return redirect()
            ->route('dokumen.index')
            ->with(
                'success',
                'Dokumen berhasil diunggah ke Google Drive dan disimpan sebagai draf.'
            );
    }

    public function index(Request $request): View
    {
        $this->authorizeDokumen($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'kategori' => [
                'nullable',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'tahun' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
            'status' => ['nullable', 'in:draft,final,arsip'],
        ]);

        $search = trim($filters['search'] ?? '');

        $dokumen = $this->queryDokumen($filters)
            ->paginate(10)
            ->withQueryString();

        return view('dokumen.daftar_dokumen.index', [
            'dokumen' => $dokumen,
            'kategori' => KategoriDokumen::query()
                ->orderBy('nama_kategori')
                ->get(),
            'tahun' => Dokumen::query()
                ->whereNotNull('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun'),
            'totalDokumen' => Dokumen::count(),
            'dokumenAktif' => Dokumen::where('status', 'final')->count(),
            'dokumenDiarsipkan' => Dokumen::where('status', 'arsip')->count(),
            'search' => $search,
            'selectedKategori' => $filters['kategori'] ?? '',
            'selectedTahun' => $filters['tahun'] ?? '',
            'selectedStatus' => $filters['status'] ?? '',
        ]);
    }

    public function show(
        Request $request,
        Dokumen $dokumen
    ): View {
        $this->authorizeDokumen($request);

        $dokumen->load(['kategori', 'uploader']);

        $fileAvailable = $this->documentStorage
            ->exists($dokumen);

        $fileChecksum = null;

        if ($fileAvailable) {
            if ($dokumen->isGoogleDriveStorage()) {
                $fileChecksum = $dokumen->checksum_sha256;
            } else {
                $fileChecksum = hash_file(
                    'sha256',
                    Storage::disk('local')->path(
                        $dokumen->path_file
                    )
                ) ?: null;
            }
        }

        $dokumen->setAttribute(
            'file_available',
            $fileAvailable
        );

        $lastDownload = $dokumen->logAktivitas()
            ->with('user')
            ->where('aksi', 'unduh_dokumen')
            ->latest('created_at')
            ->first();

        LogAktivitas::create([
            'user_id' => $request->user()->id,
            'dokumen_id' => $dokumen->id,
            'aksi' => 'lihat_detail_dokumen',
            'ip_address' => $request->ip(),
        ]);

        return view(
            'dokumen.daftar_dokumen.detail',
            compact(
                'dokumen',
                'fileChecksum',
                'lastDownload'
            )
        );
    }

    public function preview(
        Request $request,
        Dokumen $dokumen
    ): StreamedResponse {
        $this->authorizeDokumen($request);

        abort_unless(
            $this->documentStorage->exists($dokumen),
            404
        );

        $name = $dokumen->nama_file
            ?: basename($dokumen->path_file ?? 'dokumen');

        abort_unless(
            $dokumen->isGoogleDriveStorage()
                ? $dokumen->mime_type === 'application/pdf'
                : strtolower(pathinfo(
                    $dokumen->path_file,
                    PATHINFO_EXTENSION
                )) === 'pdf',
            415
        );

        try {
            $content = $this->documentStorage->read($dokumen);
        } catch (Throwable $exception) {
            report($exception);

            abort(503, 'Dokumen gagal dibaca.');
        }

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            $name,
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline'
        );
    }

    public function export(Request $request)
    {
        $this->authorizeDokumen($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'kategori' => [
                'nullable',
                'integer',
                'exists:kategori_dokumen,id',
            ],
            'tahun' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
            'status' => ['nullable', 'in:draft,final,arsip'],
        ]);

        $query = $this->queryDokumen($filters);

        $namaFile = 'daftar-dokumen-' . now()->format('Y-m-d-His') . '.xlsx';

        return Excel::download(
            new DokumenExport($query),
            $namaFile
        );
    }

    public function arsip(Request $request): View
    {
        $this->authorizeDokumen($request);

        $filters = $this->validateArsipFilters($request);
        $search = trim($filters['search'] ?? '');

        $arsipQuery = $this->queryArsipDokumen($filters);

        $dokumen = (clone $arsipQuery)
            ->paginate(8)
            ->withQueryString();

        $dokumen->getCollection()->each(function (Dokumen $item): void {
            $item->setAttribute(
                'file_available',
                $this->documentStorage->exists($item)
            );
        });

        return view('dokumen.daftar_dokumen.arsip_dokumen', [
            'dokumen' => $dokumen,
            'kategori' => KategoriDokumen::query()
                ->whereHas('dokumen', fn(Builder $query) => $query->where('status', 'arsip'))
                ->orderBy('nama_kategori')
                ->get(),
            'tahun' => Dokumen::query()
                ->where('status', 'arsip')
                ->whereNotNull('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun'),
            'totalArsip' => (clone $arsipQuery)->count(),
            'retensiRataRata' => (clone $arsipQuery)
                ->whereNotNull('retensi_tahun')
                ->avg('retensi_tahun'),
            'kapasitasArsipKb' => (int) (clone $arsipQuery)->sum('ukuran_kb'),
            'search' => $search,
            'selectedKategori' => $filters['kategori'] ?? '',
            'selectedTahun' => $filters['tahun'] ?? '',
        ]);
    }

    public function exportArsip(Request $request)
    {
        $this->authorizeDokumen($request);

        $filters = $this->validateArsipFilters($request);
        $query = $this->queryArsipDokumen($filters);

        $namaFile = 'arsip-dokumen-' . now()->format('Y-m-d-His') . '.xlsx';

        return Excel::download(
            new DokumenExport($query),
            $namaFile
        );
    }

    public function downloadBundle(Request $request)
    {
        $this->authorizeDokumen($request);

        $filters = $this->validateArsipFilters($request);

        $dokumen = $this->queryArsipDokumen($filters)->get();

        $zipPath = tempnam(
            sys_get_temp_dir(),
            'sidokspi_dokumen_'
        );

        if ($zipPath === false) {
            return back()->with(
                'error',
                'File ZIP sementara gagal dibuat.'
            );
        }

        $zip = new ZipArchive();

        if (
            $zip->open(
                $zipPath,
                ZipArchive::CREATE | ZipArchive::OVERWRITE
            ) !== true
        ) {
            @unlink($zipPath);

            return back()->with(
                'error',
                'File ZIP gagal dibuat.'
            );
        }

        $jumlahFile = 0;
        $temporaryFiles = [];

        try {
            foreach ($dokumen as $item) {
                if (! $item->hasStorageReference()) {
                    continue;
                }

                if (! $this->documentStorage->exists($item)) {
                    throw new \RuntimeException(
                        'File arsip tidak tersedia: ' . $item->id
                    );
                }

                $namaAsli = $item->nama_file
                    ?: basename($item->path_file ?? 'dokumen');

                $namaAman = preg_replace(
                    '/[^A-Za-z0-9._-]/',
                    '_',
                    basename($namaAsli)
                );

                $namaDalamZip = $item->id . '_' . $namaAman;

                $tempFile = tempnam(
                    sys_get_temp_dir(),
                    'sidokspi_file_'
                );

                if ($tempFile === false) {
                    throw new \RuntimeException(
                        'File sementara gagal dibuat.'
                    );
                }

                $temporaryFiles[] = $tempFile;

                if (
                    file_put_contents(
                        $tempFile,
                        $this->documentStorage->read($item)
                    ) === false
                ) {
                    throw new \RuntimeException(
                        'File arsip gagal ditulis.'
                    );
                }

                if (! $zip->addFile($tempFile, $namaDalamZip)) {
                    throw new \RuntimeException(
                        'File gagal dimasukkan ke ZIP.'
                    );
                }

                $jumlahFile++;
            }

            if (! $zip->close()) {
                throw new \RuntimeException(
                    'File ZIP gagal diselesaikan.'
                );
            }
        } catch (Throwable $exception) {
            report($exception);

            unset($zip);

            @unlink($zipPath);

            return back()->with(
                'error',
                'Bundel arsip gagal dibuat. Periksa ketersediaan dokumen.'
            );
        } finally {
            foreach ($temporaryFiles as $temporaryFile) {
                @unlink($temporaryFile);
            }
        }

        if ($jumlahFile === 0) {
            @unlink($zipPath);

            return back()->with(
                'warning',
                'Tidak ada file arsip yang tersedia.'
            );
        }

        return response()
            ->download(
                $zipPath,
                'bundel-arsip-dokumen-'
                    . now()->format('Y-m-d-His')
                    . '.zip'
            )
            ->deleteFileAfterSend(true);
    }
    public function archive(
        Request $request,
        Dokumen $dokumen
    ): RedirectResponse {
        $this->authorizeAdmin($request);

        DB::transaction(function () use ($dokumen, $request): void {
            $lockedDocument = Dokumen::query()
                ->lockForUpdate()
                ->findOrFail($dokumen->id);

            abort_unless($lockedDocument->status !== 'arsip', 404);

            $statusLama = $lockedDocument->status;

            $lockedDocument->update([
                'status' => 'arsip',
                'archived_at' => now(),
            ]);

            LogAktivitas::create([
                'user_id' => $request->user()->id,
                'dokumen_id' => $lockedDocument->id,
                'aksi' => 'status_dokumen_' . $statusLama . '_ke_arsip',
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()
            ->route('dokumen.index')
            ->with('success', 'Dokumen berhasil diarsipkan.');
    }

    public function updateStatus(
        Request $request,
        Dokumen $dokumen
    ): RedirectResponse {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'status' => ['required', 'in:draft,final,arsip'],
        ], [
            'status.required' => 'Pilih status dokumen.',
            'status.in' => 'Status dokumen tidak valid.',
        ]);

        $statusBaru = $validated['status'];

        DB::transaction(function () use (
            $dokumen,
            $request,
            $statusBaru
        ): void {
            $lockedDocument = Dokumen::query()
                ->lockForUpdate()
                ->findOrFail($dokumen->id);

            $statusLama = $lockedDocument->status;

            if ($statusLama === $statusBaru) {
                return;
            }

            $dataUpdate = [
                'status' => $statusBaru,
                'archived_at' => $statusBaru === 'arsip' ? now() : null,
            ];

            if ($statusLama === 'arsip' && $statusBaru !== 'arsip') {
                $dataUpdate['retensi_tahun'] = null;
            }

            $lockedDocument->update($dataUpdate);

            LogAktivitas::create([
                'user_id' => $request->user()->id,
                'dokumen_id' => $lockedDocument->id,
                'aksi' => 'status_dokumen_' . $statusLama . '_ke_' . $statusBaru,
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()
            ->route('dokumen.index')
            ->with('success', 'Status dokumen berhasil diperbarui.');
    }

    public function restore(
        Request $request,
        Dokumen $dokumen
    ): RedirectResponse {
        $this->authorizeAdmin($request);

        DB::transaction(function () use ($dokumen, $request): void {
            $lockedDocument = Dokumen::query()
                ->lockForUpdate()
                ->findOrFail($dokumen->id);

            abort_unless($lockedDocument->status === 'arsip', 404);

            $lockedDocument->update([
                'status' => 'final',
                'archived_at' => null,
                'retensi_tahun' => null,
            ]);

            LogAktivitas::create([
                'user_id' => $request->user()->id,
                'dokumen_id' => $lockedDocument->id,
                'aksi' => 'pulihkan_dokumen',
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()
            ->route('dokumen.arsip')
            ->with('success', 'Dokumen berhasil diaktifkan kembali.');
    }

    public function destroy(
        Request $request,
        Dokumen $dokumen
    ): RedirectResponse {
        $this->authorizeDokumen($request);

        try {
            if (
                $dokumen->isGoogleDriveStorage()
                && $dokumen->hasStorageReference()
            ) {
                $this->documentStorage->trash($dokumen);
            }

            DB::transaction(function () use (
                $dokumen,
                $request
            ): void {
                $lockedDocument = Dokumen::query()
                    ->lockForUpdate()
                    ->findOrFail($dokumen->id);

                LogAktivitas::where(
                    'dokumen_id',
                    $lockedDocument->id
                )->update([
                    'dokumen_id' => null,
                ]);

                LogAktivitas::create([
                    'user_id' => $request->user()->id,
                    'dokumen_id' => null,
                    'aksi' => 'hapus_dokumen',
                    'ip_address' => $request->ip(),
                ]);

                $lockedDocument->delete();
            });
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('dokumen.index')
                ->with(
                    'error',
                    'Penghapusan dokumen gagal diselesaikan.'
                );
        }

        if (
            $dokumen->isLocalStorage()
            && $dokumen->hasStorageReference()
        ) {
            try {
                $this->documentStorage->trash($dokumen);
            } catch (Throwable $exception) {
                report($exception);

                return redirect()
                    ->route('dokumen.index')
                    ->with(
                        'warning',
                        'Metadata terhapus, tetapi file lokal gagal dihapus.'
                    );
            }
        }

        return redirect()
            ->route('dokumen.index')
            ->with('success', 'Dokumen berhasil dihapus.');
    }

    public function download(
        Request $request,
        Dokumen $dokumen
    ): StreamedResponse {
        $this->authorizeDokumen($request);

        abort_unless(
            $this->documentStorage->exists($dokumen),
            404
        );

        try {
            $content = $this->documentStorage->read($dokumen);
        } catch (Throwable $exception) {
            report($exception);

            abort(503, 'Dokumen gagal diunduh.');
        }

        LogAktivitas::create([
            'user_id' => $request->user()->id,
            'dokumen_id' => $dokumen->id,
            'aksi' => 'unduh_dokumen',
            'ip_address' => $request->ip(),
        ]);

        return response()->streamDownload(
            function () use ($content): void {
                echo $content;
            },
            $dokumen->nama_file
                ?: basename($dokumen->path_file ?? 'dokumen'),
            [
                'Content-Type' => $dokumen->mime_type
                    ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    public function edit(Request $request, Dokumen $dokumen)
    {
        $this->authorizeDokumen($request);
        abort_unless(in_array($dokumen->status, ['draft', 'final'], true), 403);
        return view('file-explorer.edit', ['record' => $dokumen, 'isSk' => false]);
    }

    public function update(Request $request, Dokumen $dokumen)
    {
        $this->authorizeDokumen($request);
        $data = $request->validate([
            'nomor_dokumen' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('dokumen', 'nomor_dokumen')->ignore($dokumen->id)],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
            'tanggal_dokumen' => ['required', 'date'],
            'tahun' => ['required', 'integer', 'min:1900', 'max:' . (now()->year + 1)],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $dokumen, $data) {
            $record = Dokumen::query()->lockForUpdate()->findOrFail($dokumen->id);
            abort_unless(in_array($record->status, ['draft', 'final'], true), 403);
            $record->update($data);
            LogAktivitas::create(['user_id' => $request->user()->id, 'dokumen_id' => $record->id, 'aksi' => 'edit_dokumen', 'ip_address' => $request->ip()]);
        });
        $category = $dokumen->kategori;
        return redirect()->route('file-explorer.index', ['kategori' => $category->parent_id ?? $category->id, 'subkategori' => $category->parent_id ? $category->id : null])->with('success', 'Metadata berhasil diperbarui.');
    }
}
