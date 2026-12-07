@extends('layouts.app')

@section('title', 'Kategori Dokumen - SIDOKSPI')
@section('active-menu', 'kategori')
@section('breadcrumb', 'Master Data / Kategori Dokumen')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/kategori.css') }}?v=5">
@include('partials.sidokspi-feedback')
@endpush

@section('content')
<div class="kategori-page">

    <div class="laporan-header">
        <div class="laporan-heading">
            <div class="laporan-breadcrumb">
                MASTER DATA / KATEGORI DOKUMEN
            </div>

            <h2>Master Data Kategori Dokumen</h2>

            <p>Kelola kategori utama dan subkategori dokumen SPI.</p>
        </div>

        <button type="button"
                class="kategori-btn kategori-btn-primary"
                data-add-category>
            + Tambah Kategori
        </button>
    </div>

    <div class="laporan-panel">

        <div class="panel-heading">
            <h3>Daftar Kategori Dokumen</h3>
            <p>
                Klik kolom untuk mengubah data. Enter atau klik di luar untuk menyimpan, Esc untuk membatalkan.
            </p>
        </div>

        <div class="kategori-toolbar">

            <form action="{{ route('kategori.index') }}"
                  method="GET"
                  class="kategori-search"
                  id="kategoriSearchForm">

                <input type="text"
                       name="search"
                       id="kategoriSearchInput"
                       aria-label="Cari kategori"
                       autocomplete="off"
                       placeholder="Cari kategori atau subkategori..."
                       value="{{ $search ?? '' }}">
            </form>

            <span id="kategoriSearchStatus"
                  role="status"
                  aria-live="polite"></span>

            <div class="kategori-total" id="kategoriTotal">
                Total {{ $kategori->total() }} kategori utama
            </div>

        </div>

        <div id="kategoriSaveStatus"
             role="status"
             aria-live="polite"></div>

        <div id="kategoriResults" aria-busy="false">

            <div class="table-wrapper">

                <table class="laporan-table kategori-hierarchy-table">

                    <thead>
                        <tr>
                            <th>No.</th>

                            @foreach([
                                'kode_kategori' => 'Kode Kategori',
                                'nama_kategori' => 'Nama Kategori',
                                'keterangan' => 'Keterangan & Lingkup Naskah',
                                'dokumen_count' => 'Jumlah Berkas',
                                'status' => 'Status'
                            ] as $column => $label)

                                @php
                                    $isSorted = ($sort ?? 'kode_kategori') === $column;
                                    $isAscending = ($direction ?? 'asc') === 'asc';
                                @endphp

                                <th aria-sort="{{ $isSorted ? ($isAscending ? 'ascending' : 'descending') : 'none' }}">
                                    <a class="kategori-sort"
                                       href="{{ route('kategori.index', array_merge(request()->except('page'), [
                                           'sort' => $column,
                                           'direction' => $isSorted && $isAscending ? 'desc' : 'asc'
                                       ])) }}">

                                        <span>{{ $label }}</span>

                                        <span class="kategori-sort-icon"
                                              aria-hidden="true">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle;">
                                                @if (!$isSorted || $isAscending)
                                                    <path d="M8 20V4m-4 4 4-4 4 4"/>
                                                @endif
                                                @if (!$isSorted || !$isAscending)
                                                    <path d="M16 4v16m-4-4 4 4 4-4"/>
                                                @endif
                                            </svg>
                                        </span>

                                    </a>
                                </th>

                            @endforeach

                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        @forelse($kategori as $index => $item)

                            @php
                                $expanded = filled($search ?? '');
                                $nomor = $kategori->firstItem() + $index;
                            @endphp

                            @foreach(collect([$item])->concat($item->children) as $entry)

                                @php
                                    $isChild = $entry->parent_id !== null;
                                @endphp

                                <tr
                                    class="{{ $isChild ? 'kategori-child-row' : 'kategori-parent-row' }}"
                                    data-update-url="{{ route('kategori.update', $entry->id) }}"
                                    data-category-id="{{ $entry->id }}"
                                    @if($isChild)
                                        data-parent-id="{{ $item->id }}"
                                        @if(!$expanded) hidden @endif
                                    @endif
                                >

                                    <td>
                                        @if(!$isChild)
                                            <div class="kategori-tree-number">

                                                @if($item->children->isNotEmpty())
                                                    <button type="button"
                                                            class="kategori-tree-toggle"
                                                            data-toggle-category="{{ $item->id }}"
                                                            aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                                                            aria-label="Tampilkan atau sembunyikan subkategori">

                                                        <svg viewBox="0 0 24 24"
                                                             width="16"
                                                             height="16"
                                                             fill="none"
                                                             stroke="currentColor"
                                                             stroke-width="2"
                                                             stroke-linecap="round"
                                                             stroke-linejoin="round"
                                                             aria-hidden="true">
                                                            <path d="m9 18 6-6-6-6"/>
                                                        </svg>

                                                    </button>
                                                @else
                                                    <span class="kategori-tree-spacer"></span>
                                                @endif

                                                <span>{{ $nomor }}</span>

                                            </div>
                                        @else
                                            <span class="kategori-child-connector">
                                                &#8627;
                                            </span>
                                        @endif
                                    </td>

                                    <td>
                                        <div class="kategori-tree-code">

                                            <svg viewBox="0 0 24 24"
                                                 width="18"
                                                 height="18"
                                                 fill="none"
                                                 stroke="currentColor"
                                                 stroke-width="1.7"
                                                 stroke-linecap="round"
                                                 stroke-linejoin="round"
                                                 class="kategori-folder-icon"
                                                 aria-hidden="true">
                                                <path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3z"/>
                                            </svg>

                                            <input
                                                class="kategori-inline kategori-inline-code"
                                                name="kode_kategori"
                                                value="{{ $entry->kode_kategori }}"
                                                maxlength="10"
                                                required
                                                aria-label="Kode kategori"
                                            >

                                        </div>
                                    </td>

                                    <td>
                                        <input
                                            class="kategori-inline"
                                            name="nama_kategori"
                                            value="{{ $entry->nama_kategori }}"
                                            maxlength="100"
                                            required
                                            aria-label="Nama kategori"
                                        >

                                        @if($isChild)
                                            <div class="kategori-tree-caption">
                                                Subkategori
                                            </div>
                                        @else
                                            <div class="kategori-tree-caption">
                                                {{ $item->children->count() }} subkategori
                                            </div>
                                        @endif
                                    </td>

                                    <td>
                                        <input
                                            class="kategori-inline"
                                            name="keterangan"
                                            value="{{ $entry->keterangan }}"
                                            maxlength="255"
                                            placeholder="-"
                                            aria-label="Keterangan"
                                        >
                                    </td>

                                    <td>
                                        {{ $entry->berkas_count }} berkas
                                    </td>

                                    <td>
                                        <select
                                            class="kategori-inline kategori-inline-status"
                                            data-status="{{ $entry->status }}"
                                            name="status"
                                            aria-label="Status kategori"
                                        >
                                            <option value="aktif"
                                                @selected($entry->status === 'aktif')>
                                                Aktif
                                            </option>

                                            <option value="nonaktif"
                                                @selected($entry->status === 'nonaktif')>
                                                Nonaktif
                                            </option>
                                        </select>
                                    </td>

                                    <td>
                                        <div class="kategori-actions">

                                            @if(!$isChild)
                                                <button
                                                    type="button"
                                                    class="kategori-action action-add-child"
                                                    data-add-category
                                                    data-parent-id="{{ $entry->id }}"
                                                    data-parent-name="{{ $entry->kode_kategori }} - {{ $entry->nama_kategori }}"
                                                    title="Tambah subkategori"
                                                    aria-label="Tambah subkategori pada {{ $entry->nama_kategori }}"
                                                >
                                                    <svg viewBox="0 0 24 24"
                                                         width="18"
                                                         height="18"
                                                         fill="none"
                                                         stroke="currentColor"
                                                         stroke-width="1.8"
                                                         stroke-linecap="round"
                                                         stroke-linejoin="round"
                                                         aria-hidden="true">
                                                        <path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3z"/>
                                                        <path d="M12 10v6M9 13h6"/>
                                                    </svg>
                                                </button>
                                            @endif

                                            <a
                                                href="{{ route('kategori.edit', $entry->id) }}"
                                                class="kategori-action action-edit"
                                                title="Edit kategori"
                                                aria-label="Edit {{ $entry->nama_kategori }}"
                                            >
                                                <svg viewBox="0 0 24 24"
                                                     width="18"
                                                     height="18"
                                                     fill="none"
                                                     stroke="currentColor"
                                                     stroke-width="1.8"
                                                     stroke-linecap="round"
                                                     stroke-linejoin="round"
                                                     aria-hidden="true">
                                                    <path d="m14 5 5 5M4 20l4-1L20 7a2 2 0 0 0-3-3L5 16z"/>
                                                </svg>
                                            </a>

                                            <form
                                                action="{{ route('kategori.destroy', $entry->id) }}"
                                                method="POST"
                                                data-confirm-delete
                                            >
                                                @csrf
                                                @method('DELETE')

                                                <button
                                                    type="submit"
                                                    class="kategori-action action-delete"
                                                    title="Hapus kategori"
                                                    aria-label="Hapus {{ $entry->nama_kategori }}"
                                                    @disabled(
                                                        $entry->berkas_count > 0
                                                        || (!$isChild && $item->children->isNotEmpty())
                                                    )
                                                >
                                                    <svg viewBox="0 0 24 24"
                                                         width="18"
                                                         height="18"
                                                         fill="none"
                                                         stroke="currentColor"
                                                         stroke-width="1.8"
                                                         stroke-linecap="round"
                                                         stroke-linejoin="round"
                                                         aria-hidden="true">
                                                        <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 10v6M14 10v6"/>
                                                    </svg>
                                                </button>
                                            </form>

                                        </div>
                                    </td>

                                </tr>

                            @endforeach

                        @empty

                            <tr>
                                <td colspan="7" class="kategori-empty">
                                    {{ filled($search ?? '') ? 'Kategori tidak ditemukan.' : 'Belum ada kategori dokumen.' }}
                                </td>
                            </tr>

                        @endforelse

                    </tbody>

                </table>

            </div>

            <div class="table-footer">

                <div class="table-info">
                    Menampilkan {{ $kategori->firstItem() ?? 0 }}
                    sampai {{ $kategori->lastItem() ?? 0 }}
                    dari {{ $kategori->total() }} kategori utama
                </div>

                <div>
                    {{ $kategori->withQueryString()->links() }}
                </div>

            </div>

        </div>

    </div>

</div>

<div class="kategori-modal"
     id="modalKategori"
     role="dialog"
     aria-modal="true"
     aria-labelledby="kategori-modal-title"
     data-open-on-load="{{ $errors->any() ? 'true' : 'false' }}">

    <div class="kategori-modal-content">

        <div class="kategori-modal-header">

            <h3 id="kategori-modal-title">
                Tambah Kategori Baru
            </h3>

            <button type="button"
                    class="kategori-modal-close"
                    aria-label="Tutup modal"
                    data-close-category>
                &times;
            </button>

        </div>

        <div class="kategori-modal-body">

            <form action="{{ route('kategori.store') }}"
                  method="POST"
                  class="kategori-form"
                  id="kategoriCreateForm">

                @csrf

                <input type="hidden"
                       name="parent_id"
                       id="modal_parent_id"
                       value="{{ old('parent_id') }}">

                <div class="kategori-parent-info">

                    <span class="kategori-parent-info-label">
                        Jenis Kategori
                    </span>

                    <strong id="modal_jenis_kategori">
                        {{ old('parent_id') ? 'Subkategori' : 'Kategori Utama' }}
                    </strong>

                    <div id="modal_parent_name"
                         class="kategori-parent-name"
                         @if(!old('parent_id')) hidden @endif>
                        {{ old('parent_id') ? 'Kategori induk ID: '.old('parent_id') : '' }}
                    </div>

                    @error('parent_id')
                        <div class="kategori-error">{{ $message }}</div>
                    @enderror

                </div>

                <div class="kategori-form-group">

                    <label for="modal_kode_kategori">
                        Kode Kategori
                    </label>

                    <input type="text"
                           id="modal_kode_kategori"
                           name="kode_kategori"
                           maxlength="10"
                           placeholder="Masukkan kode kategori"
                           value="{{ old('kode_kategori') }}"
                           required>

                    @error('kode_kategori')
                        <div class="kategori-error">{{ $message }}</div>
                    @enderror

                </div>

                <div class="kategori-form-group">

                    <label for="modal_nama_kategori">
                        Nama Kategori
                    </label>

                    <input type="text"
                           id="modal_nama_kategori"
                           name="nama_kategori"
                           maxlength="100"
                           placeholder="Masukkan nama kategori"
                           value="{{ old('nama_kategori') }}"
                           required>

                    @error('nama_kategori')
                        <div class="kategori-error">{{ $message }}</div>
                    @enderror

                </div>

                <div class="kategori-form-group">

                    <label for="modal_keterangan">
                        Keterangan &amp; Lingkup Naskah
                    </label>

                    <textarea id="modal_keterangan"
                              name="keterangan"
                              maxlength="255"
                              placeholder="Masukkan keterangan kategori">{{ old('keterangan') }}</textarea>

                    @error('keterangan')
                        <div class="kategori-error">{{ $message }}</div>
                    @enderror

                </div>

                <div class="kategori-form-group">

                    <label for="modal_status">
                        Status Kategori
                    </label>

                    <select id="modal_status"
                            name="status"
                            required>

                        <option value="aktif"
                            @selected(old('status', 'aktif') === 'aktif')>
                            Aktif Digunakan
                        </option>

                        <option value="nonaktif"
                            @selected(old('status') === 'nonaktif')>
                            Nonaktif
                        </option>

                    </select>

                    @error('status')
                        <div class="kategori-error">{{ $message }}</div>
                    @enderror

                </div>

                <div class="kategori-form-footer">

                    <button type="button"
                            class="kategori-btn kategori-btn-cancel"
                            data-close-category>
                        Batal
                    </button>

                    <button type="submit"
                            class="kategori-btn kategori-btn-primary"
                            id="kategoriSubmitButton">
                        Simpan Kategori
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
@endsection

@push('scripts')
<script src="{{ asset('js/kategori.js') }}?v=5" defer></script>
@endpush
