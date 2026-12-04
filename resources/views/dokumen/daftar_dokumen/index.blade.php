@extends('layouts.app')

@section('title', 'Daftar Dokumen - SIDOKSPI')
@section('active-menu', 'documents')
@section('breadcrumb', 'Dokumen / Daftar Dokumen')
@section('search-action', route('dokumen.index'))

@push('styles')
<link rel="stylesheet" href="{{ asset('asset/css/daftar-dokumen.css') }}">
@endpush

@section('content')

@php
    $isAdmin = auth()->user()->role === 'admin';
@endphp

<section class="page-heading">
    <div class="page-heading-copy">
        <div class="eyebrow">
            Portal SPI <span aria-hidden="true">›</span> Beranda Administrasi
        </div>

        <h1>Daftar Dokumen Pengawasan</h1>

        <p class="page-description">
            Kelola dan telusuri seluruh berkas audit operasional, laporan hasil audit (LHA), KKP, dan arsip dokumen SPI PDAM Tirta Pinang dalam repositori berbasis kepatuhan.
        </p>
    </div>

    <div class="heading-actions">
        <a
            href="{{ route('dokumen.export', request()->only(['search', 'kategori', 'tahun', 'status'])) }}"
            class="button export-button"
            title="Ekspor data dokumen ke Excel"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/>
            </svg>
            Ekspor Data
        </a>

        <a class="button primary" href="{{ route('dokumen.create') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/>
            </svg>
            Unggah Dokumen
        </a>
    </div>
</section>

<section class="stats-grid">
    <article class="stat-card">
        <div class="stat-content">
            <div class="stat-label">Total Dokumen Terdaftar</div>
            <div class="stat-value">
                {{ number_format($totalDokumen, 0, ',', '.') }}
            </div>
            <span class="stat-note">Seluruh dokumen tersimpan</span>
        </div>

        <span class="stat-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M4 6h6l2 2h8v11H4z"/>
                <path d="M4 8h16"/>
            </svg>
        </span>
    </article>

    <article class="stat-card">
        <div class="stat-content">
            <div class="stat-label">Dokumen Aktif</div>
            <div class="stat-value value-teal">
                {{ number_format($dokumenAktif, 0, ',', '.') }}
            </div>
            <span class="stat-note">Dokumen berstatus aktif</span>
        </div>

        <span class="stat-icon teal">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="m12 3 2.2 2 3-.1.8 2.9 2.5 1.7-1 2.8 1 2.8-2.5 1.7-.8 2.9-3-.1-2.2 2-2.2-2-3 .1-.8-2.9-2.5-1.7 1-2.8-1-2.8 2.5-1.7.8-2.9 3 .1L12 3Z"/>
                <path d="m8.5 12 2.2 2.2 4.8-4.8"/>
            </svg>
        </span>
    </article>

    <article class="stat-card">
        <div class="stat-content">
            <div class="stat-label">Dokumen Diarsipkan</div>
            <div class="stat-value value-gray">
                {{ number_format($dokumenDiarsipkan, 0, ',', '.') }}
            </div>
            <span class="stat-note">Dokumen masuk arsip</span>
        </div>

        <span class="stat-icon gray">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="4" y="4" width="16" height="16" rx="2"/>
                <path d="M8 8h8m-8 4h8m-8 4h5"/>
            </svg>
        </span>
    </article>
</section>

<section class="table-panel">
    <div class="panel-heading">
        <div>
            <h2>Daftar Dokumen Pengawasan</h2>
            <p>
                Kelola, telusuri, dan pantau seluruh dokumen pengawasan SPI yang tersimpan dalam sistem.
            </p>
        </div>

        <span class="panel-total">
            {{ number_format($dokumen->total(), 0, ',', '.') }} dokumen
        </span>
    </div>

    <div class="audit-strip">
        <span class="audit-title">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="m12 3 8 3v5c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-3Z"/>
                <path d="m9 12 2 2 4-4"/>
            </svg>
            Audit Ledger Kearsipan Digital SPI — Terenkripsi Server Mandiri Tirta Pinang
        </span>

        <span class="audit-updated">
            Terakhir diperbarui:
            {{ now()->locale('id')->translatedFormat('d M Y H:i') }} WIB
        </span>
    </div>

    <form class="filter-bar" method="GET" action="{{ route('dokumen.index') }}">
        <label class="filter-control search-control">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="10.8" cy="10.8" r="6.8"/>
                <path d="m16 16 5 5"/>
            </svg>

            <input
                type="search"
                name="search"
                value="{{ $search }}"
                placeholder="Cari nomor dokumen, judul berkas, atau pengunggah..."
                aria-label="Cari dokumen"
            >
        </label>

        <label class="filter-control">
            <select name="kategori" aria-label="Filter kategori">
                <option value="">Semua Kategori</option>

                @foreach ($kategori as $itemKategori)
                    <option
                        value="{{ $itemKategori->id }}"
                        @selected((string) $selectedKategori === (string) $itemKategori->id)
                    >
                        {{ $itemKategori->nama_kategori }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="filter-control">
            <select name="tahun" aria-label="Filter tahun">
                <option value="">Semua Tahun</option>

                @foreach ($tahun as $year)
                    <option
                        value="{{ $year }}"
                        @selected((string) $selectedTahun === (string) $year)
                    >
                        {{ $year }}
                    </option>
                @endforeach
            </select>
        </label>

        <label class="filter-control">
            <select name="status" aria-label="Filter status">
                <option value="">Semua Status</option>
                <option value="final" @selected($selectedStatus === 'final')>Aktif</option>
                <option value="draft" @selected($selectedStatus === 'draft')>Draf</option>
                <option value="arsip" @selected($selectedStatus === 'arsip')>Arsip</option>
            </select>
        </label>

        <button class="button primary filter-submit" type="submit">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M4 5h16M7 12h10m-7 7h4"/>
            </svg>
            Terapkan
        </button>

        <a class="reset-link" href="{{ route('dokumen.index') }}">
            Reset
        </a>
    </form>

    <div class="table-scroll">
        <table class="document-table">
            <thead>
                <tr>
                    <th class="column-number">No.</th>
                    <th>Nomor Dokumen</th>
                    <th>Judul Berkas Dokumen</th>
                    <th>Kategori</th>
                    <th>Tanggal</th>
                    <th>Pengunggah</th>
                    <th>Status</th>
                    <th class="column-actions">Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($dokumen as $item)
                    @php
                        $uploaderName = $item->uploader?->nama_lengkap ?? 'Tidak diketahui';

                        $uploaderInitials = collect(explode(' ', trim($uploaderName)))
                            ->filter()
                            ->take(2)
                            ->map(fn ($part) => mb_substr($part, 0, 1))
                            ->implode('');

                        $statusClass = match ($item->status) {
                            'arsip' => 'archived',
                            'draft' => 'draft',
                            default => '',
                        };

                        $statusLabel = match ($item->status) {
                            'final' => 'Aktif',
                            'draft' => 'Draf',
                            'arsip' => 'Arsip',
                            default => ucfirst($item->status),
                        };
                    @endphp

                    <tr>
                        <td class="number-cell">
                            {{ $dokumen->firstItem() + $loop->index }}
                        </td>

                        <td>
                            <span class="doc-number">
                                {{ $item->nomor_dokumen ?: '—' }}
                            </span>
                        </td>

                        <td class="document-title-cell">
                            <span class="doc-title" title="{{ $item->judul }}">
                                {{ $item->judul }}
                            </span>

                            <span class="file-meta">
                                {{ $item->nama_file ?: 'Dokumen digital' }}

                                @if ($item->ukuran_kb)
                                    · {{ number_format($item->ukuran_kb / 1024, 1, ',', '.') }} MB
                                @endif
                            </span>
                        </td>

                        <td>
                            <span class="category-badge">
                                {{ $item->kategori?->nama_kategori ?? 'Tanpa kategori' }}
                            </span>
                        </td>

                        <td class="date-cell">
                            {{ $item->tanggal_dokumen?->locale('id')->translatedFormat('d M Y') ?? '—' }}
                        </td>

                        <td>
                            <span class="uploader">
                                <span class="uploader-avatar">
                                    {{ mb_strtoupper($uploaderInitials ?: 'U') }}
                                </span>
                                <span class="uploader-name">{{ $uploaderName }}</span>
                            </span>
                        </td>

                        <td>
                            @if ($isAdmin)
                                <details class="status-menu">
                                    <summary
                                        class="status status-clickable {{ $statusClass }}"
                                        title="Klik untuk mengubah status dokumen"
                                        aria-label="Status {{ $statusLabel }}. Klik untuk mengubah status."
                                    >
                                        {{ $statusLabel }}
                                    </summary>

                                    <div class="status-menu-list">
                                        <span class="status-menu-hint">Ubah status dokumen</span>

                                        <form
                                            action="{{ route('dokumen.updateStatus', $item->id) }}"
                                            method="POST"
                                            onsubmit="return confirm('Apakah Anda yakin ingin mengubah status dokumen ini menjadi Draf?');"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <button
                                                type="submit"
                                                name="status"
                                                value="draft"
                                                class="status-menu-option {{ $item->status === 'draft' ? 'current' : '' }}"
                                                {{ $item->status === 'draft' ? 'disabled' : '' }}
                                            >
                                                Draf
                                                @if ($item->status === 'draft') ✓ @endif
                                            </button>
                                        </form>

                                        <form
                                            action="{{ route('dokumen.updateStatus', $item->id) }}"
                                            method="POST"
                                            onsubmit="return confirm('Apakah Anda yakin ingin mengubah status dokumen ini menjadi Aktif?');"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <button
                                                type="submit"
                                                name="status"
                                                value="final"
                                                class="status-menu-option {{ $item->status === 'final' ? 'current' : '' }}"
                                                {{ $item->status === 'final' ? 'disabled' : '' }}
                                            >
                                                Aktif
                                                @if ($item->status === 'final') ✓ @endif
                                            </button>
                                        </form>

                                        <form
                                            action="{{ route('dokumen.updateStatus', $item->id) }}"
                                            method="POST"
                                            onsubmit="return confirm('Apakah Anda yakin ingin mengubah status dokumen ini menjadi Arsip?');"
                                        >
                                            @csrf
                                            @method('PATCH')

                                            <button
                                                type="submit"
                                                name="status"
                                                value="arsip"
                                                class="status-menu-option {{ $item->status === 'arsip' ? 'current' : '' }}"
                                                {{ $item->status === 'arsip' ? 'disabled' : '' }}
                                            >
                                                Arsip
                                                @if ($item->status === 'arsip') ✓ @endif
                                            </button>
                                        </form>
                                    </div>
                                </details>
                            @else
                                <span class="status {{ $statusClass }}">
                                    {{ $statusLabel }}
                                </span>
                            @endif
                        </td>

                        <td>
                            <span class="actions">
                                <a
                                    href="{{ route('dokumen.show', $item->id) }}"
                                    class="action-button"
                                    aria-label="Lihat dokumen"
                                    title="Lihat detail dokumen"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </a>

                                <a
                                    href="{{ route('dokumen.download', $item->id) }}"
                                    class="action-button"
                                    aria-label="Unduh dokumen"
                                    title="Unduh dokumen"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/>
                                    </svg>
                                </a>

                                @if ($isAdmin && $item->status !== 'arsip')
                                    <form
                                        action="{{ route('dokumen.archive', $item->id) }}"
                                        method="POST"
                                        onsubmit="return confirm('Apakah Anda yakin ingin mengarsipkan dokumen ini?');"
                                    >
                                        @csrf

                                        <button
                                            class="action-button archive-button"
                                            type="submit"
                                            aria-label="Arsipkan dokumen"
                                            title="Arsipkan dokumen"
                                        >
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path d="M3 5h18v4H3z"/>
                                                <path d="M5 9v11h14V9"/>
                                                <path d="M9 13h6"/>
                                                <path d="M9 16h6"/>
                                            </svg>
                                        </button>
                                    </form>
                                @endif

                                <form
                                    action="{{ route('dokumen.destroy', $item->id) }}"
                                    method="POST"
                                    onsubmit="return confirm('Apakah Anda yakin ingin menghapus dokumen ini? Data dan file dokumen akan dihapus secara permanen.');"
                                >
                                    @csrf
                                    @method('DELETE')

                                    <button
                                        class="action-button delete-button"
                                        type="submit"
                                        aria-label="Hapus dokumen"
                                        title="Hapus dokumen"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                            <path d="M3 6h18"/>
                                            <path d="M8 6V4h8v2"/>
                                            <path d="m19 6-1 14H6L5 6"/>
                                            <path d="M10 11v5m4-5v5"/>
                                        </svg>
                                    </button>
                                </form>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="empty-cell" colspan="8">
                            {{ $search !== '' || $selectedKategori !== '' || $selectedTahun !== '' || $selectedStatus !== ''
                                ? 'Tidak ada dokumen yang sesuai dengan filter.'
                                : 'Belum ada dokumen untuk ditampilkan.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="table-footer">
        <span class="pagination-summary">
            @if ($dokumen->total() > 0)
                Menampilkan
                <strong>{{ $dokumen->firstItem() }}–{{ $dokumen->lastItem() }}</strong>
                dari
                <strong>{{ number_format($dokumen->total(), 0, ',', '.') }}</strong>
                total data
            @else
                Menampilkan <strong>0</strong> dari <strong>0</strong> total data
            @endif
        </span>

        <div class="pagination">
            {{ $dokumen->onEachSide(1)->links() }}
        </div>
    </div>
</section>

<aside class="integrity">
    <div class="integrity-copy">
        <span class="integrity-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="m12 3 8 3v5c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-3Z"/>
                <path d="m9 12 2.5 2.5L16 9"/>
            </svg>
        </span>

        <span class="integrity-text">
            <strong>Integritas Audit Internal SPI PDAM Tirta Pinang</strong>
            <span>
                Setiap berkas audit dilindungi tanda tangan elektronik dan checksum hash SHA-256 untuk menjamin orisinalitas data bukti pengawasan.
            </span>
        </span>
    </div>

    <span class="integrity-badge" aria-disabled="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <circle cx="12" cy="12" r="9"/>
            <path d="m8 12 2.5 2.5L16 9"/>
        </svg>
        Validasi Integritas Dokumen
    </span>
</aside>

@endsection