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
            in_array($request->user()->role, ['admin', 'staf_spi', 'auditee'], true),
            403
        );
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($request->user()?->canManageFiles(), 403);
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
        $this->authorizeManage($request);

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
        $this->authorizeManage($request);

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
                    'status' => Dokumen::STATUS_AKTIF,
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
                'Dokumen berhasil diunggah ke Google Drive dan disimpan sebagai berkas aktif.'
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
            'status' => ['nullable', 'in:aktif,arsip'],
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
            'dokumenAktif' => Dokumen::where('status', 'aktif')->count(),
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

    public function preview(Request $request, Dokumen $dokumen): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeDokumen($request);
        abort_unless($this->documentStorage->exists($dokumen), 404);
        $name = $dokumen->nama_file ?: basename($dokumen->path_file ?? 'dokumen');
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        abort_unless(in_array($extension, ['pdf', 'docx', 'xlsx'], true), 415);
        if ($extension === 'pdf' && $dokumen->isGoogleDriveStorage()) {
            abort_unless($dokumen->mime_type === 'application/pdf', 415);
        }
        try {
            $content = $this->documentStorage->read($dokumen);
            if ($extension !== 'pdf') {
                return response(\App\Services\OfficePreview::render($content, $extension), 200, [
                    'Content-Type' => 'text/html; charset=UTF-8',
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'",
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'Dokumen gagal dibaca atau pratinjau tidak tersedia.');
        }
        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $name, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'], 'inline');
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
            'status' => ['nullable', 'in:aktif,arsip'],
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
    public function archive(Request $request, Dokumen $dokumen): RedirectResponse
    {
        $this->authorizeManage($request);
        DB::transaction(function () use ($request, $dokumen): void {
            $record = Dokumen::query()->lockForUpdate()->findOrFail($dokumen->id);
            abort_unless($record->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
            $record->update(['status' => Dokumen::STATUS_ARSIP, 'archived_at' => now()]);
            LogAktivitas::create([
                'user_id' => $request->user()->id,
                'dokumen_id' => $record->id,
                'aksi' => 'arsipkan_dokumen',
                'ip_address' => $request->ip(),
            ]);
        });
        return redirect()->route('dokumen.arsip')->with('success', 'Berkas berhasil diarsipkan dan terkunci.');
    }

    public function updateStatus(Request $request, Dokumen $dokumen): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless($dokumen->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
        $request->validate(['status' => ['required', 'in:arsip']]);
        return $this->archive($request, $dokumen);
    }

    public function restore(Request $request, Dokumen $dokumen): RedirectResponse
    {
        abort(403, 'Arsip tidak dapat diaktifkan kembali.');
    }

    public function destroy(Request $request, Dokumen $dokumen): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless($dokumen->isAktif(), 403, 'Arsip tidak dapat dihapus.');
        $trashed = null;
        $local = null;

        try {
            DB::transaction(function () use ($request, $dokumen, &$trashed, &$local): void {
                $record = Dokumen::query()->lockForUpdate()->findOrFail($dokumen->id);
                abort_unless($record->isAktif(), 403, 'Arsip tidak dapat dihapus.');
                if ($record->hasStorageReference()) {
                    if ($record->isGoogleDriveStorage()) {
                        // Jangan menyentuh Drive sebelum pemeriksaan status di dalam lock.
                        $this->documentStorage->trash($record);
                        $trashed = $record;
                    } elseif ($record->isLocalStorage()) {
                        $local = $record;
                    }
                }
                LogAktivitas::where('dokumen_id', $record->id)->update(['dokumen_id' => null]);
                LogAktivitas::create([
                    'user_id' => $request->user()->id,
                    'aksi' => 'hapus_dokumen',
                    'ip_address' => $request->ip(),
                ]);
                $record->delete();
            });
        } catch (Throwable $exception) {
            if ($trashed) {
                try {
                    $this->documentStorage->restoreTrashed($trashed);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                    report($exception);
                    return back()->with('error', 'Penghapusan gagal; hubungi admin untuk memeriksa file di Trash Google Drive.');
                }
            }
            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $exception;
            }
            report($exception);
            return back()->with('error', 'Penghapusan berkas gagal diselesaikan.');
        }

        if ($local) {
            try {
                $this->documentStorage->trash($local);
            } catch (Throwable $exception) {
                report($exception);
                return redirect()->route('file-explorer.index')->with('warning', 'Metadata terhapus, tetapi file lokal lama gagal dibersihkan.');
            }
        }

        return redirect()->route('file-explorer.index')->with('success', 'Berkas berhasil dihapus.');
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
        $this->authorizeManage($request);
        abort_unless($dokumen->isAktif(), 403);
        return view('file-explorer.edit', ['record' => $dokumen, 'isSk' => false]);
    }

    public function update(Request $request, Dokumen $dokumen)
    {
        $this->authorizeManage($request);
        abort_unless($dokumen->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
        $data = $request->validate([
            'nomor_dokumen' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('dokumen', 'nomor_dokumen')->ignore($dokumen->id)],
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:10000'],
            'tanggal_dokumen' => ['required', 'date'],
            'tahun' => ['required', 'integer', 'min:1900', 'max:' . (now()->year + 1)],
            'file' => ['nullable', 'file', 'mimes:pdf,docx,xlsx', 'max:20480'],
        ]);
        $file = $data['file'] ?? null;
        unset($data['file']);
        $newStorage = null;
        $previous = null;
        try {
            DB::transaction(function () use ($request, $dokumen, $data, $file, &$newStorage, &$previous): void {
                $record = Dokumen::query()->lockForUpdate()->findOrFail($dokumen->id);
                abort_unless($record->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
                $changes = $data;
                if ($file) {
                    $category = KategoriDokumen::query()->lockForUpdate()->findOrFail($record->kategori_id);
                    if (!$category->canReceiveDocuments()) {
                        throw ValidationException::withMessages(['file' => 'Kategori tidak dapat menerima berkas.']);
                    }
                    $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'berkas.' . $file->extension(), 255, '');
                    $previous = clone $record;
                    $newStorage = $this->documentStorage->upload($category, $file, $name);
                    $changes = array_merge($changes, $newStorage, ['nama_file' => $name]);
                }
                $record->update($changes);
                LogAktivitas::create(['user_id' => $request->user()->id, 'dokumen_id' => $record->id, 'aksi' => $file ? 'ganti_file_dokumen' : 'edit_dokumen', 'ip_address' => $request->ip()]);
            });
        } catch (Throwable $exception) {
            if (filled($newStorage['google_drive_file_id'] ?? null)) {
                try {
                    $this->documentStorage->trashUploadedFile($newStorage['google_drive_file_id']);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
            if ($exception instanceof ValidationException || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                throw $exception;
            }
            report($exception);
            return back()->withInput()->withErrors(['file' => 'Pembaruan berkas gagal. File sebelumnya dipertahankan.']);
        }

        $category = $dokumen->kategori;
        $redirect = redirect()->route('file-explorer.index', ['kategori' => $category?->parent_id ?? $category?->id, 'subkategori' => $category?->parent_id ? $category->id : null]);
        if ($previous && $previous->hasStorageReference()) {
            try {
                $this->documentStorage->trash($previous);
            } catch (Throwable $exception) {
                report($exception);
                return $redirect->with('warning', 'Berkas baru tersimpan. File lama belum berhasil dipindahkan ke Trash.');
            }
        }
        return $redirect->with('success', $file ? 'Berkas dan metadata berhasil diperbarui.' : 'Metadata berhasil diperbarui.');
    }

}
