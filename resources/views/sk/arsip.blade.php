@extends('layouts.app')

@section('title', 'Arsip SK - SIDOKSPI')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/sidokspi-register.css') }}?v=2">
@endpush

@section('content')
<div class="archive-page">
<section class="archive-heading"><div><div class="archive-eyebrow">KELOLA SK / ARSIP SK</div><h1>Arsip Surat Keputusan (SK)</h1><p class="archive-description">Kelola dan telusuri Surat Keputusan yang telah diarsipkan.</p></div><div class="archive-heading-actions">@if (\Illuminate\Support\Facades\Route::has('sk.arsip.bundle'))<a class="archive-button" href="{{ route('sk.arsip.bundle', request()->query()) }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></svg>Unduh Bundel (.zip)</a>@endif
@if (\Illuminate\Support\Facades\Route::has('sk.arsip.export'))<a class="archive-button" href="{{ route('sk.arsip.export', request()->query()) }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h5"/></svg>Ekspor Daftar Arsip</a>@endif
</div></section><section class="archive-stats">
<article class="archive-stat-card"><div><div class="archive-stat-label">Total SK Diarsipkan</div><div class="archive-stat-value">{{ $totalArsip }}</div><span class="archive-stat-note">Surat Keputusan berstatus arsip</span></div><span class="archive-stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16v13H4zM3 4h18v3H3zM9 11h6"/></svg></span></article>
<article class="archive-stat-card"><div><div class="archive-stat-label">Tahun Arsip</div><div class="archive-stat-value">{{ $tahun->count() }}</div><span class="archive-stat-note">Tahun penetapan yang tercatat</span></div><span class="archive-stat-icon archive-stat-icon-teal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16v15H4zM4 10h16M8 3v5M16 3v5"/></svg></span></article>
<article class="archive-stat-card"><div><div class="archive-stat-label">Hasil Ditampilkan</div><div class="archive-stat-value">{{ $suratKeputusan->count() }}</div><span class="archive-stat-note">Data pada halaman ini</span></div><span class="archive-stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 3h14v18H5zM8 12l3 3 5-6"/></svg></span></article>
</section><section class="archive-panel"><div class="archive-audit-strip"><div class="archive-audit-title">Register Arsip Surat Keputusan</div><span class="archive-audit-note">Total {{ $totalArsip }} arsip</span></div><form class="archive-filter-bar" method="GET" action="{{ route('sk.arsip') }}"><label class="archive-filter-control archive-search-control"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 16l5 5M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0"/></svg><input type="search" name="search" value="{{ $search }}" placeholder="Cari nomor SK, judul, atau tentang..." aria-label="Cari arsip SK"></label><label class="archive-filter-control"><select name="tahun" aria-label="Tahun"><option value="">Semua Tahun</option>@foreach ($tahun as $item)<option value="{{ $item }}" @selected((string) $selectedTahun === (string) $item)>{{ $item }}</option>@endforeach</select></label><button class="archive-button archive-apply-button" type="submit">Terapkan</button><a class="archive-reset-link" href="{{ route('sk.arsip') }}" title="Reset filter" aria-label="Reset filter"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4v6h6M3 10a9 9 0 1 1 2 9"/></svg></a></form>
<div class="archive-table-scroll">

            <table class="archive-table">

                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nomor SK</th>
                        <th>Judul Keputusan</th>
                        <th>Tentang / Perihal</th>
                        <th>Tanggal Penetapan</th>
                        <th>Tahun</th>
                        <th>Pengunggah</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($suratKeputusan as $index => $sk)

                        <tr>

                            <td>
                                {{ $suratKeputusan->firstItem() + $index }}
                            </td>

                            <td>
                                <span class="archive-doc-number">

                                    {{ $sk->nomor_sk }}
                                </span>
                            </td>

                            <td>
                                <strong>{{ $sk->judul }}</strong>
                            </td>

                            <td>
                                {{ \Illuminate\Support\Str::limit($sk->tentang, 65) }}
                            </td>

                            <td>
                                {{ $sk->tanggal_penetapan
                                    ? $sk->tanggal_penetapan->format('d M Y')
                                    : '-' }}
                            </td>

                            <td>{{ $sk->tahun ?? '-' }}</td>

                            <td>
                                {{ $sk->uploader->nama_lengkap ?? '-' }}
                            </td>

                            <td>
                                <span class="archive-status">

                                    Arsip
                                </span>
                            </td>

                            <td>
                                <div class="archive-actions">
                                    <a class="archive-action-button" href="{{ route('sk.show', $sk) }}" title="Detail SK" aria-label="Detail SK">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </a>
                                    @if($sk->file_available)
                                        <a class="archive-action-button" href="{{ route('sk.download', $sk) }}" title="Unduh SK" aria-label="Unduh SK">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg>
                                        </a>
                                    @endif
                                    <span title="Arsip terkunci">Terkunci</span>
                                </div>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="9" class="archive-empty-cell">{{ $search !== '' || $selectedTahun !== '' ? 'Tidak ada arsip yang sesuai dengan filter.' : 'Belum ada SK yang diarsipkan.' }}</td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        <div class="archive-table-footer"><span>Menampilkan {{ $suratKeputusan->firstItem() ?? 0 }} sampai {{ $suratKeputusan->lastItem() ?? 0 }} dari {{ $suratKeputusan->total() }} arsip</span><div class="archive-pagination">{{ $suratKeputusan->onEachSide(1)->links() }}</div></div></section><aside class="archive-policy-note"><span class="archive-policy-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16v13H4zM3 4h18v3H3zM9 11h6"/></svg></span><span><strong>Ketentuan Pengelolaan Arsip SK</strong><span>Surat Keputusan arsip tetap tersimpan dan terkunci; tidak dapat diedit, dihapus, atau diaktifkan kembali.</span></span></aside></div>
@endsection
