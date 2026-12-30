<?php

namespace App\Http\Controllers;

use App\Models\SuratKeputusan;
use App\Models\LogAktivitas;
use App\Exports\SuratKeputusanExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use App\Models\KategoriDokumen;
use App\Services\GoogleDrive\GoogleDriveSuratKeputusanService;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;
use ZipArchive;

class SuratKeputusanController extends Controller
{
    public function __construct(
        private GoogleDriveSuratKeputusanService $skStorage
    ) {}

    private function authorizeSK(Request $request): void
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
        abort_unless(
            $request->user()?->role === 'admin',
            403,
            'Hanya Administrator yang dapat menghapus Surat Keputusan.'
        );
    }

    private function queryArsipSK(array $filters): Builder
    {
        $search = trim($filters['search'] ?? '');

        return SuratKeputusan::query()
            ->with(['uploader', 'kategori.parent'])
            ->where('status', 'arsip')
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('nomor_sk', 'like', "%{$search}%")
                        ->orWhere('judul', 'like', "%{$search}%")
                        ->orWhere('tentang', 'like', "%{$search}%")
                        ->orWhereHas('uploader', function (Builder $uploader) use ($search) {
                            $uploader->where(
                                'nama_lengkap',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->when(isset($filters['tahun']), function (Builder $query) use ($filters) {
                $query->where('tahun', $filters['tahun']);
            })
            ->orderByDesc('tanggal_penetapan')
            ->orderByDesc('created_at');
    }

    private function validateArsipFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'tahun' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
        ]);
    }



    public function index(Request $request): View
    {
        $this->authorizeSK($request);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'tahun' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . (now()->year + 1),
            ],
            'status' => ['nullable', 'in:aktif,arsip'],
        ]);

        $search = trim($filters['search'] ?? '');

        $suratKeputusan = SuratKeputusan::query()
            ->with(['uploader', 'kategori.parent'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('nomor_sk', 'like', "%{$search}%")
                        ->orWhere('judul', 'like', "%{$search}%")
                        ->orWhere('tentang', 'like', "%{$search}%")
                        ->orWhereHas('uploader', function ($uploader) use ($search) {
                            $uploader->where(
                                'nama_lengkap',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->when(isset($filters['tahun']), function (Builder $query) use ($filters) {
                $query->where('tahun', $filters['tahun']);
            })
            ->when(isset($filters['status']), function (Builder $query) use ($filters) {
                $query->where('status', $filters['status']);
            })
            ->orderByDesc('tanggal_penetapan')
            ->orderByDesc('created_at')
            ->paginate(8)
            ->withQueryString();

        return view('sk.index', [
            'suratKeputusan' => $suratKeputusan,
            'totalSk' => SuratKeputusan::count(),
            'skBerlaku' => SuratKeputusan::where('status', 'aktif')->count(),
            'skArsip' => SuratKeputusan::where('status', 'arsip')->count(),

            'tahun' => SuratKeputusan::whereNotNull('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun'),

            'search' => $search,
            'selectedTahun' => $filters['tahun'] ?? '',
            'selectedStatus' => $filters['status'] ?? '',
        ]);
    }



    public function create(Request $request): View
    {
        $this->authorizeManage($request);

        return view('sk.create', [
            'kategori' => KategoriDokumen::query()
                ->whereNull('parent_id')
                ->where('status', 'aktif')
                ->with(['children' => fn($query) => $query->orderBy('nama_kategori')])
                ->orderBy('nama_kategori')
                ->get(),
            'tahunAnggaran' => range(now()->year + 1, now()->year - 10),
        ]);
    }



    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'kategori_id' => ['required', 'integer', 'exists:kategori_dokumen,id'],
            'nomor_sk' => [
                'required',
                'string',
                'max:100',
                'unique:surat_keputusan,nomor_sk',
            ],
            'judul' => [
                'required',
                'string',
                'min:10',
                'max:255',
            ],
            'tentang' => [
                'required',
                'string',
                'min:20',
                'max:500',
            ],
            'tanggal_penetapan' => [
                'required',
                'date',
            ],
            'file' => [
                'required',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
        ]);

        $kategori = KategoriDokumen::findOrFail($validated['kategori_id']);

        if (! $kategori->canReceiveDocuments()) {
            throw ValidationException::withMessages([
                'kategori_id' => 'Pilih kategori aktif yang tidak memiliki subkategori.',
            ]);
        }

        $file = $validated['file'];

        $originalName = preg_replace(
            '/[\x00-\x1F\x7F]/u',
            '',
            basename(str_replace('\\', '/', $file->getClientOriginalName()))
        );

        $originalName = Str::limit(
            $originalName ?: 'surat-keputusan.pdf',
            255,
            ''
        );

        $storage = null;

        try {
            $storage = $this->skStorage->upload($kategori, $file, $originalName);

            DB::transaction(function () use ($request, $validated, $storage, $originalName): void {
                $kategori = KategoriDokumen::query()->lockForUpdate()->findOrFail($validated['kategori_id']);

                if (! $kategori->canReceiveDocuments()) {
                    throw new \RuntimeException('Kategori tidak lagi dapat menerima Surat Keputusan.');
                }

                $sk = SuratKeputusan::create(array_merge([
                    'kategori_id' => $kategori->id,
                    'uploader_id' => $request->user()->id,
                    'nomor_sk' => $validated['nomor_sk'],
                    'judul' => $validated['judul'],
                    'tentang' => $validated['tentang'],
                    'tanggal_penetapan' => $validated['tanggal_penetapan'],
                    'tahun' => date('Y', strtotime($validated['tanggal_penetapan'])),
                    'nama_file' => $originalName,
                    'status' => SuratKeputusan::STATUS_AKTIF,
                ], $storage));

                LogAktivitas::create([
                    'user_id' => $request->user()->id,
                    'sk_id' => $sk->id,
                    'aksi' => 'tambah_surat_keputusan',
                    'ip_address' => $request->ip(),
                ]);
            });
        } catch (Throwable $exception) {
            report($exception);

            if (filled($storage['google_drive_file_id'] ?? null)) {
                try {
                    $this->skStorage->trashUploadedFile($storage['google_drive_file_id']);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            return back()->withInput()->withErrors([
                'file' => 'Surat Keputusan gagal disimpan ke Google Drive. Silakan coba kembali.',
            ]);
        }

        return redirect()
            ->route('sk.index')
            ->with('success', 'Surat Keputusan berhasil ditambahkan.');
    }



    public function show(
        Request $request,
        SuratKeputusan $suratKeputusan
    ): View {
        $this->authorizeSK($request);

        $suratKeputusan->load(['uploader', 'kategori.parent']);

        $suratKeputusan->setAttribute(
            'file_available',
            $this->skStorage->exists($suratKeputusan)
        );

        LogAktivitas::create(['user_id' => $request->user()->id, 'sk_id' => $suratKeputusan->id, 'aksi' => 'lihat_detail_sk', 'ip_address' => $request->ip()]);
        return view('sk.show', compact('suratKeputusan'));
    }



    public function download(
        Request $request,
        SuratKeputusan $suratKeputusan
    ) {
        $this->authorizeSK($request);

        abort_unless($this->skStorage->exists($suratKeputusan), 404);

        try {
            $content = $this->skStorage->read($suratKeputusan);
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'Surat Keputusan gagal diunduh.');
        }

        LogAktivitas::create(['user_id' => $request->user()->id, 'sk_id' => $suratKeputusan->id, 'aksi' => 'unduh_sk', 'ip_address' => $request->ip()]);

        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $suratKeputusan->nama_file ?: 'surat-keputusan.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }




    public function updateStatus(Request $request, SuratKeputusan $suratKeputusan): RedirectResponse
    {
        $this->authorizeManage($request);
        abort_unless($suratKeputusan->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
        $request->validate(['status' => ['required', 'in:arsip']]);
        return $this->simpanArsip($request, $suratKeputusan);
    }

    public function simpanArsip(Request $request, SuratKeputusan $suratKeputusan): RedirectResponse
    {
        $this->authorizeManage($request);
        DB::transaction(function () use ($request, $suratKeputusan): void {
            $record = SuratKeputusan::query()->lockForUpdate()->findOrFail($suratKeputusan->id);
            abort_unless($record->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
            $record->update(['status' => SuratKeputusan::STATUS_ARSIP, 'archived_at' => now()]);
            LogAktivitas::create([
                'user_id' => $request->user()->id,
                'sk_id' => $record->id,
                'aksi' => 'arsipkan_sk',
                'ip_address' => $request->ip(),
            ]);
        });
        return redirect()->route('sk.arsip')->with('success', 'Berkas berhasil diarsipkan dan terkunci.');
    }

    public function arsip(Request $request): View
    {
        $this->authorizeSK($request);

        $filters = $this->validateArsipFilters($request);
        $search = trim($filters['search'] ?? '');

        $arsipQuery = $this->queryArsipSK($filters);

        $suratKeputusan = (clone $arsipQuery)
            ->paginate(8)
            ->withQueryString();

        $suratKeputusan->getCollection()->each(function (SuratKeputusan $item): void {
            $item->setAttribute(
                'file_available',
                $this->skStorage->exists($item)
            );
        });

        return view('sk.arsip', [
            'suratKeputusan' => $suratKeputusan,
            'totalArsip' => (clone $arsipQuery)->count(),

            'tahun' => SuratKeputusan::query()
                ->where('status', 'arsip')
                ->whereNotNull('tahun')
                ->distinct()
                ->orderByDesc('tahun')
                ->pluck('tahun'),

            'search' => $search,
            'selectedTahun' => $filters['tahun'] ?? '',
        ]);
    }

    public function exportArsip(Request $request)
    {
        $this->authorizeSK($request);

        $filters = $this->validateArsipFilters($request);
        $query = $this->queryArsipSK($filters);

        $namaFile = 'arsip-surat-keputusan-' . now()->format('Y-m-d-His') . '.xlsx';

        return Excel::download(
            new SuratKeputusanExport($query),
            $namaFile
        );
    }

    public function downloadBundle(Request $request)
    {
        $this->authorizeSK($request);

        $filters = $this->validateArsipFilters($request);
        $suratKeputusan = $this->queryArsipSK($filters)->get();

        $zipPath = tempnam(sys_get_temp_dir(), 'sidokspi_sk_');

        if ($zipPath === false) {
            return back()->with('error', 'File ZIP sementara gagal dibuat.');
        }

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);

            return back()->with('error', 'File ZIP gagal dibuat.');
        }

        $jumlahFile = 0;
        $temporaryFiles = [];

        try {
            foreach ($suratKeputusan as $item) {
                if (! $item->hasStorageReference()) {
                    continue;
                }

                if (! $this->skStorage->exists($item)) {
                    throw new \RuntimeException('File arsip SK tidak tersedia: ' . $item->id);
                }

                $namaAsli = $item->nama_file ?: 'surat-keputusan.pdf';
                $namaAman = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($namaAsli));
                $tempFile = tempnam(sys_get_temp_dir(), 'sidokspi_sk_file_');

                if ($tempFile === false) {
                    throw new \RuntimeException('File sementara gagal dibuat.');
                }

                $temporaryFiles[] = $tempFile;

                if (
                    file_put_contents($tempFile, $this->skStorage->read($item)) === false
                    || ! $zip->addFile($tempFile, $item->id . '_' . $namaAman)
                ) {
                    throw new \RuntimeException('File gagal dimasukkan ke ZIP.');
                }

                $jumlahFile++;
            }

            if (! $zip->close()) {
                throw new \RuntimeException('File ZIP gagal diselesaikan.');
            }
        } catch (Throwable $exception) {
            report($exception);
            unset($zip);
            @unlink($zipPath);

            return back()->with('error', 'Bundel arsip SK gagal dibuat.');
        } finally {
            foreach ($temporaryFiles as $temporaryFile) {
                @unlink($temporaryFile);
            }
        }

        if ($jumlahFile === 0) {
            @unlink($zipPath);

            return back()->with(
                'warning',
                'Tidak ada file PDF arsip SK yang tersedia untuk dimasukkan ke ZIP.'
            );
        }

        $namaZip = 'bundel-arsip-sk-' . now()->format('Y-m-d-His') . '.zip';

        return response()
            ->download($zipPath, $namaZip)
            ->deleteFileAfterSend(true);
    }

    public function edit(Request $request, SuratKeputusan $suratKeputusan)
    {
        $this->authorizeManage($request);
        abort_unless($suratKeputusan->isAktif(), 403);
        return view('file-explorer.edit', ['record' => $suratKeputusan, 'isSk' => true]);
    }

    public function update(Request $request, SuratKeputusan $suratKeputusan)
    {
        $this->authorizeManage($request);
        abort_unless($suratKeputusan->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
        $data = $request->validate([
            'nomor_sk' => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('surat_keputusan', 'nomor_sk')->ignore($suratKeputusan->id)],
            'judul' => ['required', 'string', 'min:10', 'max:255'],
            'tentang' => ['required', 'string', 'min:20', 'max:500'],
            'tanggal_penetapan' => ['required', 'date'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);
        $file = $data['file'] ?? null;
        unset($data['file']);
        $data['tahun'] = \Illuminate\Support\Carbon::parse($data['tanggal_penetapan'])->year;
        $newStorage = null;
        $previous = null;
        try {
            DB::transaction(function () use ($request, $suratKeputusan, $data, $file, &$newStorage, &$previous): void {
                $record = SuratKeputusan::query()->lockForUpdate()->findOrFail($suratKeputusan->id);
                abort_unless($record->isAktif(), 403, 'Berkas arsip tidak dapat diubah.');
                $changes = $data;
                if ($file) {
                    $category = KategoriDokumen::query()->lockForUpdate()->findOrFail($record->kategori_id);
                    if (!$category->canReceiveDocuments()) {
                        throw ValidationException::withMessages(['file' => 'Kategori tidak dapat menerima berkas.']);
                    }
                    $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName()))) ?: 'berkas.' . $file->extension(), 255, '');
                    $previous = clone $record;
                    $newStorage = $this->skStorage->upload($category, $file, $name);
                    $changes = array_merge($changes, $newStorage, ['nama_file' => $name]);
                }
                $record->update($changes);
                LogAktivitas::create(['user_id' => $request->user()->id, 'sk_id' => $record->id, 'aksi' => $file ? 'ganti_file_sk' : 'edit_sk', 'ip_address' => $request->ip()]);
            });
        } catch (Throwable $exception) {
            if (filled($newStorage['google_drive_file_id'] ?? null)) {
                try {
                    $this->skStorage->trashUploadedFile($newStorage['google_drive_file_id']);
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

        $category = $suratKeputusan->kategori;
        $redirect = redirect()->route('file-explorer.index', ['kategori' => $category?->parent_id ?? $category?->id, 'subkategori' => $category?->parent_id ? $category->id : null]);
        if ($previous && $previous->hasStorageReference()) {
            try {
                $this->skStorage->trash($previous);
            } catch (Throwable $exception) {
                report($exception);
                return $redirect->with('warning', 'Berkas baru tersimpan. File lama belum berhasil dipindahkan ke Trash.');
            }
        }
        return $redirect->with('success', $file ? 'Berkas dan metadata berhasil diperbarui.' : 'Metadata berhasil diperbarui.');
    }

    public function destroy(Request $request, SuratKeputusan $suratKeputusan): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless($suratKeputusan->isAktif(), 403, 'Arsip tidak dapat dihapus.');
        $trashed = null;
        $local = null;

        try {
            DB::transaction(function () use ($request, $suratKeputusan, &$trashed, &$local): void {
                $record = SuratKeputusan::query()->lockForUpdate()->findOrFail($suratKeputusan->id);
                abort_unless($record->isAktif(), 403, 'Arsip tidak dapat dihapus.');
                if ($record->hasStorageReference()) {
                    if ($record->isGoogleDriveStorage()) {
                        // Jangan menyentuh Drive sebelum pemeriksaan status di dalam lock.
                        $this->skStorage->trash($record);
                        $trashed = $record;
                    } elseif ($record->isLocalStorage()) {
                        $local = $record;
                    }
                }
                LogAktivitas::where('sk_id', $record->id)->update(['sk_id' => null]);
                LogAktivitas::create([
                    'user_id' => $request->user()->id,
                    'aksi' => 'hapus_sk',
                    'ip_address' => $request->ip(),
                ]);
                $record->delete();
            });
        } catch (Throwable $exception) {
            if ($trashed) {
                try {
                    $this->skStorage->restoreTrashed($trashed);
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
                $this->skStorage->trash($local);
            } catch (Throwable $exception) {
                report($exception);
                return redirect()->route('file-explorer.index')->with('warning', 'Metadata terhapus, tetapi file lokal lama gagal dibersihkan.');
            }
        }

        return redirect()->route('file-explorer.index')->with('success', 'Berkas berhasil dihapus.');
    }

    public function preview(Request $request, SuratKeputusan $suratKeputusan)
    {
        $this->authorizeSK($request);
        abort_unless($this->skStorage->exists($suratKeputusan), 404);
        try {
            $content = $this->skStorage->read($suratKeputusan);
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'SK gagal dibaca.');
        }
        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $suratKeputusan->nama_file ?: 'surat-keputusan.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

}
