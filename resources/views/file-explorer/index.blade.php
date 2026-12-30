
@extends('layouts.app')

@section('title', 'File Explorer - SIDOKSPI')
@section('active-menu', 'file-explorer')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/pengguna.css') }}">
<link rel="stylesheet" href="{{ asset('css/file-explorer.css') }}?v=3">
@endpush

@section('content')

<div class="pengguna-page explorer-page">

    <header class="pengguna-header">
        <div>
            <div class="pengguna-eyebrow">MENU UTAMA / FILE EXPLORER</div>
            <h2>File Explorer</h2>
            <p>Telusuri dokumen dan surat keputusan dalam penyimpanan SIDOKSPI.</p>
        </div>

        @if(auth()->user()?->canManageFiles())
        <details class="explorer-upload">
            <summary class="pengguna-btn pengguna-btn-primary">+ Unggah File</summary>
            <div class="explorer-upload-menu">
                <a href="{{ route('dokumen.create') }}">Unggah Dokumen</a>
                <a href="{{ route('sk.create') }}">Unggah SK</a>
            </div>
        </details>
        @endif
    </header>

    <section class="pengguna-panel">

        <div class="pengguna-panel-heading">
            <h3>Penyimpanan Berkas Aktif</h3>

            <div class="explorer-breadcrumb">
                <a class="explorer-all-files-btn"
                   href="{{ route('file-explorer.index') }}">
                    Semua Berkas
                </a>

                @if($parent)
                    <span class="explorer-breadcrumb-separator">/</span>

                    @if($child)
                        <a class="explorer-breadcrumb-link"
                           href="{{ route('file-explorer.index', ['kategori' => $parent->id]) }}">
                            {{ $parent->nama_kategori }}
                        </a>

                        <span class="explorer-breadcrumb-separator">/</span>

                        <span class="explorer-breadcrumb-current">
                            {{ $child->nama_kategori }}
                        </span>
                    @else
                        <span class="explorer-breadcrumb-current">
                            {{ $parent->nama_kategori }}
                        </span>
                    @endif
                @endif
            </div>
        </div>

        <form id="explorer-filter"
              class="explorer-filter"
              action="{{ route('file-explorer.index') }}"
              method="GET">

            <input
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Cari nomor, judul, atau nama berkas..."
                aria-label="Cari berkas"
            >

            <select name="jenis" aria-label="Jenis berkas">
                <option value="">Semua Jenis</option>
                <option value="dokumen" @selected(request('jenis') === 'dokumen')>Dokumen</option>
                <option value="sk" @selected(request('jenis') === 'sk')>Surat Keputusan</option>
            </select>

            <select name="kategori" aria-label="Kategori">
                <option value="">Semua Kategori</option>

                @foreach($kategori as $item)
                    <option value="{{ $item->id }}"
                        @selected($parent?->id == $item->id)>
                        {{ $item->nama_kategori }}
                    </option>
                @endforeach
            </select>

        <select name="subkategori"
        id="subkategori"
        aria-label="Subkategori">

    <option value="">Semua Subkategori</option>

    @if($parent)
        @foreach($parent->children as $item)
            <option value="{{ $item->id }}"
                @selected((string) ($child?->id ?? '') === (string) $item->id)>
                {{ $item->nama_kategori }}
            </option>
        @endforeach
    @endif

</select>

            <select name="tahun" aria-label="Tahun">
                <option value="">Semua Tahun</option>
                @foreach($years as $year)
                    <option value="{{ $year }}"
                        @selected((string) request('tahun') === (string) $year)>
                        {{ $year }}
                    </option>
                @endforeach
            </select>

            <input type="hidden" name="status" value="aktif">

            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="direction" value="{{ $direction }}">

            <a class="pengguna-btn pengguna-btn-cancel"
               href="{{ route('file-explorer.index', array_filter(['kategori' => $parent?->id, 'subkategori' => $child?->id])) }}"
               title="Reset filter"
               aria-label="Reset filter">
                <svg width="18" height="18" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M3 12a9 9 0 1 1 3 7M3 4v8h8"/>
                </svg>
            </a>

            <noscript>
                <button class="pengguna-btn pengguna-btn-primary">Terapkan</button>
            </noscript>
        </form>

        <div id="explorer-results">

            @if($showFolders)
                <div class="explorer-folders">
                    @forelse($folders as $folder)
                        <a class="explorer-folder"
                           href="{{ route('file-explorer.index', array_merge(
                               request()->except(['page', 'kategori', 'subkategori']),
                               $parent
                                   ? ['kategori' => $parent->id, 'subkategori' => $folder->id]
                                   : ['kategori' => $folder->id]
                           )) }}">

                            <svg viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="1.6">
                                <path d="M3 6h7l2 2h9v12H3z"/>
                            </svg>

                            <span>
                                <strong>{{ $folder->nama_kategori }}</strong>
                                <small>{{ $folder->kode_kategori }}</small>
                            </span>
                        </a>
                    @empty
                        <p>Tidak ada folder yang sesuai.</p>
                    @endforelse
                </div>
            @endif

            @if($showFiles)

                @if($isSearching)
                    <div class="pengguna-panel-heading">
                        <h3>Hasil Pencarian</h3>
                        <p>
                            {{ $files->total() }} berkas ditemukan dalam
                            {{ $child?->nama_kategori ?? $parent?->nama_kategori ?? 'Semua Berkas' }}.
                        </p>
                    </div>
                @endif

                <div class="pengguna-table-wrap">
                    <table class="pengguna-table">
                        <thead>
                            <tr>
                                <th>No.</th>

                                @foreach([
                                    'nomor' => 'Nomor',
                                    'judul' => 'Judul / Nama Berkas',
                                    'jenis' => 'Jenis',
                                    'tahun' => 'Tahun',
                                    'status' => 'Status'
                                ] as $key => $label)
                                    <th>
                                        <a class="pengguna-sort {{ $sort === $key ? 'is-active' : '' }}"
                                           href="{{ route('file-explorer.index', array_merge(
                                               request()->except('page'),
                                               [
                                                   'sort' => $key,
                                                   'direction' => $sort === $key && $direction === 'asc' ? 'desc' : 'asc'
                                               ]
                                           )) }}">
                                            {{ $label }}
                                            <span>{{ $sort === $key ? ($direction === 'asc' ? '↑' : '↓') : '↕' }}</span>
                                        </a>
                                    </th>
                                @endforeach

                                <th>Kategori / Subkategori</th>
                                <th>Aksi</th>
                                @if(auth()->user()?->canManageFiles())
                                    <th class="sid-archive-column">Arsip</th>
                                @endif
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($files as $file)
                                @php($category = $categories->get($file->kategori_id))
                                @php($prefix = $file->jenis === 'sk' ? 'sk' : 'dokumen')

                                <tr>
                                    <td>{{ $files->firstItem() + $loop->index }}</td>

                                    <td class="pengguna-name">
                                        {{ $file->nomor }}
                                    </td>

                                    <td>
                                        {{ $file->judul }}
                                        <small class="explorer-filename">
                                            {{ $file->nama_file }}
                                        </small>
                                    </td>

                                    <td>
                                        <span class="pengguna-role">
                                            {{ $file->jenis === 'sk' ? 'SK' : 'Dokumen' }}
                                        </span>
                                    </td>

                                    <td>{{ $file->tahun }}</td>

                                    <td>
                                        <span class="pengguna-status {{ $file->status === 'aktif' ? 'status-aktif' : 'status-nonaktif' }}">
                                            {{ ucfirst($file->status) }}
                                        </span>
                                    </td>

                                    <td>
                                        {{ $category?->parent?->nama_kategori ?? $category?->nama_kategori ?? '-' }}

                                        @if($category?->parent)
                                            <small class="explorer-filename">
                                                {{ $category->nama_kategori }}
                                            </small>
                                        @endif
                                    </td>

                                    <td>
                                        <div class="pengguna-actions sid-table-actions">
                                            <a class="pengguna-action action-edit sid-file-action"
                                               href="{{ route($prefix . '.show', $file->id) }}"
                                               title="Detail" aria-label="Detail">
                                                <svg viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="1.7">
                                                    <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                                                    <circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </a>



                                            <a class="pengguna-action action-edit sid-file-action"
                                               href="{{ route($prefix . '.download', $file->id) }}"
                                               title="Unduh" aria-label="Unduh">
                                                <svg viewBox="0 0 24 24" fill="none"
                                                     stroke="currentColor" stroke-width="1.7">
                                                    <path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>
                                                </svg>
                                            </a>
                                            @include('partials.file-actions', ['fileId' => $file->id, 'fileStatus' => $file->status, 'actionGroup' => 'regular', 'showLabels' => false, 'fileLabel' => $file->judul])
                                        </div>
                                    </td>
                                    @if(auth()->user()?->canManageFiles())
                                        <td class="sid-archive-column">
                                            @include('partials.file-actions', ['fileId' => $file->id, 'fileStatus' => $file->status, 'actionGroup' => 'archive', 'showLabels' => false, 'fileLabel' => $file->judul])
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ auth()->user()?->canManageFiles() ? 9 : 8 }}" class="pengguna-empty">
                                        Tidak ada berkas yang ditemukan.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="pengguna-footer">
                    <span>
                        Menampilkan {{ $files->firstItem() ?? 0 }}
                        sampai {{ $files->lastItem() ?? 0 }}
                        dari {{ $files->total() }} berkas
                    </span>

                    <div class="pengguna-pagination">
                        {{ $files->links() }}
                    </div>
                </div>

            @endif
        </div>
    </section>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/file-explorer.js') }}?v=5" defer></script>
@endpush
