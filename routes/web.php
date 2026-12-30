<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileExplorerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\SuratKeputusanController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\KategoriDokumenController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\LogAktivitasController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\GoogleDriveAuthController;

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| LOGIN
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store');
});


/*
|--------------------------------------------------------------------------
| ROUTE PENGGUNA YANG SUDAH LOGIN
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | HOME
    |--------------------------------------------------------------------------
    */

    Route::get('/', function () {
        return redirect()->route('dashboard');
    })->name('home');


    /*
    |--------------------------------------------------------------------------
    | DASHBOARD BERDASARKAN ROLE
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard', function () {

        $role = strtolower(trim(auth()->user()->role));

        if ($role === 'admin') {
            return redirect()->route('dashboard.admin');
        }

        if ($role === 'staf_spi') {
            return redirect()->route('file-explorer.index');
        }

        if ($role === 'auditee') {
            return redirect()->route('file-explorer.index');
        }

        abort(403, 'Role pengguna tidak memiliki akses dashboard.');
    })->name('dashboard');


    /*
    |--------------------------------------------------------------------------
    | NOTIFIKASI
    |--------------------------------------------------------------------------
    */

    Route::get('/notifikasi', [NotifikasiController::class, 'index'])
        ->name('notifikasi.index');

    Route::patch('/notifikasi/{id}/baca', [NotifikasiController::class, 'markAsRead'])
        ->name('notifikasi.read');

    Route::patch('/notifikasi/baca-semua', [NotifikasiController::class, 'markAllAsRead'])
        ->name('notifikasi.read-all');


    /*
    |--------------------------------------------------------------------------
    | DASHBOARD ADMIN
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin')->group(function () {

        Route::get('/dashboard/admin', [DashboardController::class, 'index'])
            ->name('dashboard.admin');

        Route::get('/google-drive/connect', [GoogleDriveAuthController::class, 'redirect'])
            ->name('google-drive.connect');

        Route::get('/google-drive/callback', [GoogleDriveAuthController::class, 'callback'])
            ->name('google-drive.callback');
    });

    /*
    |--------------------------------------------------------------------------
    | DASHBOARD STAF SPI
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:staf_spi')->group(function () {

        Route::get('/dashboard/staf', fn () => redirect()->route('file-explorer.index'))
            ->name('dashboard.staf');
    });


    /*
    |--------------------------------------------------------------------------
    | DOKUMEN, SK, PENCARIAN, DAN LAPORAN
    | ADMIN DAN STAF SPI
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin,staf_spi,auditee')->group(function () {


        /*
        |--------------------------------------------------------------------------
        | LIVE SEARCH
        |--------------------------------------------------------------------------
        */

        Route::get('/pencarian', [SearchController::class, 'index'])
            ->name('pencarian.index');


        /*
        |--------------------------------------------------------------------------
        | DOKUMEN
        |--------------------------------------------------------------------------
        */

        Route::get('/dokumen/{dokumen}/edit', [DokumenController::class, 'edit'])->middleware('role:admin,staf_spi')->name('dokumen.edit');
        Route::put('/dokumen/{dokumen}', [DokumenController::class, 'update'])->middleware('role:admin,staf_spi')->name('dokumen.update');

        Route::get('/sk/{suratKeputusan}/edit', [SuratKeputusanController::class, 'edit'])->middleware('role:admin,staf_spi')->name('sk.edit');
        Route::put('/sk/{suratKeputusan}', [SuratKeputusanController::class, 'update'])->middleware('role:admin,staf_spi')->name('sk.update');

        Route::get('/file-explorer', [FileExplorerController::class, 'index'])->name('file-explorer.index');

        Route::get('/dokumen', fn(\Illuminate\Http\Request $request) => redirect()->route('file-explorer.index', array_merge($request->only(['search','kategori','subkategori','tahun','status','sort','direction']), ['jenis' => 'dokumen'])))
            ->name('dokumen.index');

        Route::get('/dokumen/export', [DokumenController::class, 'export'])
            ->name('dokumen.export');

        Route::get('/dokumen/create', [DokumenController::class, 'create'])
            ->middleware('role:admin,staf_spi')->name('dokumen.create');

        Route::post('/dokumen', [DokumenController::class, 'store'])
            ->middleware('role:admin,staf_spi')->name('dokumen.store');


        /*
        |--------------------------------------------------------------------------
        | ARSIP DOKUMEN
        |--------------------------------------------------------------------------
        */

        Route::get('/dokumen/arsip', [DokumenController::class, 'arsip'])
            ->name('dokumen.arsip');

        Route::get('/dokumen/arsip/export', [DokumenController::class, 'exportArsip'])
            ->name('dokumen.arsip.export');

        Route::get('/dokumen/arsip/bundle', [DokumenController::class, 'downloadBundle'])
            ->name('dokumen.arsip.bundle');


        /*
        |--------------------------------------------------------------------------
        | AKSI DOKUMEN ADMIN DAN STAF
        |--------------------------------------------------------------------------
        */

        Route::get('/dokumen/{dokumen}/preview', [DokumenController::class, 'preview'])
            ->name('dokumen.preview');

        Route::get('/dokumen/{dokumen}/download', [DokumenController::class, 'download'])
            ->name('dokumen.download');

        Route::delete('/dokumen/{dokumen}', [DokumenController::class, 'destroy'])
            ->middleware('role:admin')->name('dokumen.destroy');

        Route::get('/dokumen/{dokumen}', [DokumenController::class, 'show'])
            ->name('dokumen.show');


        /*
        |--------------------------------------------------------------------------
        | SURAT KEPUTUSAN
        |--------------------------------------------------------------------------
        */

        Route::get('/sk', fn(\Illuminate\Http\Request $request) => redirect()->route('file-explorer.index', array_merge($request->only(['search','kategori','subkategori','tahun','status','sort','direction']), ['jenis' => 'sk'])))
            ->name('sk.index');

        Route::get('/sk/create', [SuratKeputusanController::class, 'create'])
            ->middleware('role:admin,staf_spi')->name('sk.create');

        Route::post('/sk', [SuratKeputusanController::class, 'store'])
            ->middleware('role:admin,staf_spi')->name('sk.store');


        /*
        |--------------------------------------------------------------------------
        | ARSIP SURAT KEPUTUSAN
        |--------------------------------------------------------------------------
        */

        Route::get('/sk/arsip', [SuratKeputusanController::class, 'arsip'])
            ->name('sk.arsip');

        Route::get('/sk/arsip/export', [SuratKeputusanController::class, 'exportArsip'])
            ->name('sk.arsip.export');

        Route::get('/sk/arsip/bundle', [SuratKeputusanController::class, 'downloadBundle'])
            ->name('sk.arsip.bundle');


        /*
        |--------------------------------------------------------------------------
        | AKSI SURAT KEPUTUSAN ADMIN DAN STAF
        |--------------------------------------------------------------------------
        */

        Route::get('/sk/{suratKeputusan}/download', [
            SuratKeputusanController::class,
            'download'
        ])->name('sk.download');

        Route::get('/sk/{suratKeputusan}/preview', [SuratKeputusanController::class, 'preview'])->name('sk.preview');
        Route::delete('/sk/{suratKeputusan}', [SuratKeputusanController::class, 'destroy'])->middleware('role:admin')->name('sk.destroy');

        Route::get('/sk/{suratKeputusan}', [
            SuratKeputusanController::class,
            'show'
        ])->name('sk.show');


        /*
        |--------------------------------------------------------------------------
        | LAPORAN
        |--------------------------------------------------------------------------
        */

        Route::get('/laporan/dokumen', [LaporanController::class, 'dokumen'])
            ->middleware('role:admin,staf_spi')->name('laporan.dokumen');

        Route::get('/laporan/sk', [LaporanController::class, 'sk'])
            ->middleware('role:admin,staf_spi')->name('laporan.sk');
    });


    /*
    |--------------------------------------------------------------------------
    | AKSI PERUBAHAN STATUS DOKUMEN KHUSUS ADMIN
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin,staf_spi')->group(function () {

        Route::patch('/dokumen/{dokumen}/status', [
            DokumenController::class,
            'updateStatus'
        ])->name('dokumen.updateStatus');

        Route::post('/dokumen/{dokumen}/archive', [
            DokumenController::class,
            'archive'
        ])->name('dokumen.archive');

        Route::post('/dokumen/{dokumen}/restore', [
            DokumenController::class,
            'restore'
        ])->name('dokumen.restore');
    });


    /*
    |--------------------------------------------------------------------------
    | AKSI PERUBAHAN STATUS SK KHUSUS ADMIN
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin,staf_spi')->group(function () {

        Route::patch('/sk/{suratKeputusan}/status', [
            SuratKeputusanController::class,
            'updateStatus'
        ])->name('sk.updateStatus');

        Route::post('/sk/{suratKeputusan}/archive', [
            SuratKeputusanController::class,
            'simpanArsip'
        ])->name('sk.simpanArsip');
    });


    /*
    |--------------------------------------------------------------------------
    | MASTER DATA
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin,staf_spi')->group(function () {
        Route::resource('kategori', KategoriDokumenController::class)
            ->except(['show'])
            ->names('kategori');
    });

    Route::middleware('role:admin')->group(function () {
        Route::resource('pengguna', UserController::class)
            ->except(['show'])
            ->names('pengguna');



    });


    /*
    |--------------------------------------------------------------------------
    | LOGOUT
    |--------------------------------------------------------------------------
    */

    Route::get('/log-aktivitas', [LogAktivitasController::class, 'index'])
        ->middleware('role:admin,auditee')->name('log-aktivitas.index');

    Route::middleware('role:admin,staf_spi,auditee')->group(function () {
        Route::get('/profil', [ProfilController::class, 'index'])->name('profil.index');
        Route::put('/profil', [ProfilController::class, 'update'])->name('profil.update');
    });

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');
});
