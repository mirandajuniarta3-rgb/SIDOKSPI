
@php
    $prefix = $isSk ? 'sk' : 'dokumen';
    $kind = $isSk ? 'Surat Keputusan' : 'Dokumen';
    $number = $isSk ? 'nomor_sk' : 'nomor_dokumen';
    $date = $isSk ? 'tanggal_penetapan' : 'tanggal_dokumen';
    $description = $isSk ? 'tentang' : 'deskripsi';

    $category = $editing ? $record->kategori : null;

    $back = route('file-explorer.index', $category ? [
        'kategori' => $category->parent_id ?? $category->id,
        'subkategori' => $category->parent_id ? $category->id : null
    ] : []);

    $dateValue = old(
        $date,
        $editing ? $record->$date?->format('Y-m-d') : now()->format('Y-m-d')
    );
@endphp

<div class="pengguna-page unified-file">

    <header class="pengguna-header">
        <div>
            <div class="pengguna-eyebrow">
                FILE EXPLORER / {{ $editing ? 'EDIT' : 'UNGGAH' }} BERKAS
            </div>

            <h2>{{ $editing ? 'Edit' : 'Unggah' }} {{ $kind }}</h2>

            <p>
                {{ $editing
                    ? 'Perbarui metadata berkas yang tersimpan.'
                    : 'Tambahkan berkas ke penyimpanan privat SIDOKSPI.' }}
            </p>
        </div>
    </header>

    <form
        class="pengguna-panel"
        method="POST"
        action="{{ $editing ? route($prefix.'.update', $record) : route($prefix.'.store') }}"
        enctype="multipart/form-data"
    >

        @csrf

        @if($editing)
            @method('PUT')
        @endif

        <div class="pengguna-panel-heading">
            <h3>Informasi {{ $kind }}</h3>
            <p>Lengkapi kolom bertanda *.</p>
        </div>

        @if($errors->any())
            <div class="uf-errors" role="alert">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="uf-layout">

            {{-- METADATA --}}
            <section class="uf-section">

                <h3>
                    <span class="uf-icon">
                        <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"
                            fill="none" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/>
                        </svg>
                    </span>
                    Metadata &amp; Identitas
                </h3>

                <div class="uf-field">
                    <label for="{{ $number }}">Nomor {{ $kind }} *</label>

                    <input
                        id="{{ $number }}"
                        name="{{ $number }}"
                        value="{{ old($number, $record?->$number) }}"
                        placeholder="{{ $isSk ? 'Contoh: 188.4/012/SK-DIR/2026' : 'Contoh: DOK/SPI/2026/001' }}"
                        maxlength="100"
                        required
                    >
                </div>

                <div class="uf-field">
                    <label for="judul">Judul {{ $kind }} *</label>

                    <input
                        id="judul"
                        name="judul"
                        value="{{ old('judul', $record?->judul) }}"
                        placeholder="Masukkan judul berkas"
                        maxlength="255"
                        @if($isSk) minlength="10" @endif
                        required
                    >
                </div>

                @if($editing)

                    <div class="uf-grid">
                        <div class="uf-field">
                            <label>Kategori</label>

                            <input
                                value="{{ $category?->parent?->nama_kategori ?? $category?->nama_kategori }}"
                                readonly
                            >
                        </div>

                        <div class="uf-field">
                            <label>Subkategori</label>

                            <input
                                value="{{ $category?->parent_id ? $category->nama_kategori : '-' }}"
                                readonly
                            >
                        </div>
                    </div>

                @else

                    @include('partials.category-picker', [
                        'gridClass' => 'uf-grid',
                        'fieldClass' => 'uf-field',
                        'labelClass' => '',
                        'selectClass' => '',
                        'errorClass' => 'uf-error'
                    ])

                @endif

                <div class="uf-grid">

                    <div class="uf-field">
                        <label for="tahun">
                            {{ $isSk ? 'Tahun SK' : 'Tahun Anggaran' }} *
                        </label>

                        @if($isSk)

                            <input
                                id="tahun"
                                data-auto-year
                                value="{{ substr($dateValue, 0, 4) }}"
                                readonly
                            >

                        @elseif($editing)

                            <input
                                id="tahun"
                                type="number"
                                name="tahun"
                                min="1900"
                                max="{{ now()->year + 1 }}"
                                value="{{ old('tahun', $record->tahun) }}"
                                required
                            >

                        @else

                            <select id="tahun" name="tahun" required>
                                @foreach($tahunAnggaran as $year)
                                    <option
                                        value="{{ $year }}"
                                        @selected((string)old('tahun', now()->year) === (string)$year)
                                    >
                                        {{ $year }}
                                    </option>
                                @endforeach
                            </select>

                        @endif
                    </div>

                    <div class="uf-field">
                        <label for="file-date">
                            {{ $isSk ? 'Tanggal Penetapan' : 'Tanggal Dokumen / Pengesahan' }} *
                        </label>

                        <input
                            id="file-date"
                            type="date"
                            name="{{ $date }}"
                            value="{{ $dateValue }}"
                            required
                        >
                    </div>

                </div>

                @if($isSk && !$editing)

                    <div class="uf-field">
                        <label for="status">Status *</label>

                        <select id="status" name="status" required>
                            <option value="final" @selected(old('status', 'final') === 'final')>
                                Final
                            </option>

                            <option value="draft" @selected(old('status') === 'draft')>
                                Draft
                            </option>
                        </select>
                    </div>

                @endif

                <div class="uf-field">
                    <label for="description">
                        {{ $isSk ? 'Tentang / Perihal *' : 'Deskripsi & Ringkasan Berkas' }}
                    </label>

                    <textarea
                        id="description"
                        name="{{ $description }}"
                        placeholder="Tuliskan ringkasan atau perihal berkas..."
                        rows="5"
                        @if($isSk)
                            required minlength="20" maxlength="500"
                        @else
                            maxlength="10000"
                        @endif
                    >{{ old($description, $record?->$description) }}</textarea>
                </div>

            </section>

            {{-- LAMPIRAN --}}
            <aside class="uf-side">

                <section class="uf-section">

                    <h3>
                        <span class="uf-icon">
                            <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"
                                fill="none" stroke="currentColor" stroke-width="1.7"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/>
                            </svg>
                        </span>

                        Berkas Lampiran

                        <span class="uf-private">Privat</span>
                    </h3>

                    @if($editing)

                        <div class="uf-existing">
                            <strong>{{ $record->nama_file }}</strong>

                            <span>{{ $record->ukuran_kb }} KB</span>

                            <a
                                class="pengguna-btn pengguna-btn-cancel"
                                href="{{ route($prefix.'.show', $record) }}"
                            >
                                Lihat Berkas
                            </a>
                        </div>

                        <p class="uf-muted">
                            Lampiran dan kategori tidak diubah pada form edit ini.
                        </p>

                    @else

                        <div id="file-dropzone" class="uf-drop">

                            <svg viewBox="0 0 24 24" width="32" height="32"
                                fill="none" stroke="currentColor" stroke-width="1.7">
                                <path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/>
                            </svg>

                            <strong>Tarik &amp; lepas berkas di sini</strong>

                            <label for="document-file">Pilih berkas</label>

                            <input
                                id="document-file"
                                type="file"
                                name="file"
                                accept="{{ $isSk ? '.pdf' : '.pdf,.docx,.xlsx' }}"
                                data-max-size="{{ $isSk ? 10 : 20 }}"
                                required
                            >

                            {{-- SCAN BERKAS: DOKUMEN DAN SK --}}
                            <div class="uf-scan-area">

                                <div class="uf-scan-info">
                                    <strong>Atau pindai dokumen</strong>

                                    <small>
                                        Pindai dokumen menggunakan kamera dan gabungkan
                                        hasilnya menjadi PDF.
                                    </small>
                                </div>

                                <button
                                    type="button"
                                    id="open-scanner"
                                    class="uf-scan-button"
                                >
                                    <svg
                                        xmlns="http://www.w3.org/2000/svg"
                                        width="18"
                                        height="18"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    >
                                        <path d="M14 5h-4l-2 3H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-3z"/>
                                        <circle cx="12" cy="14" r="3"/>
                                    </svg>

                                    Scan Berkas
                                </button>

                            </div>

                            <small>
                                {{ $isSk ? 'PDF, maksimal 10 MB' : 'PDF, DOCX, XLSX, maksimal 20 MB' }}
                            </small>

                        </div>

                        <div id="selected-file" class="uf-existing" hidden>

                            <strong id="selected-file-name"></strong>

                            <span id="selected-file-size"></span>

                            <button
                                type="button"
                                id="remove-selected-file"
                                class="pengguna-btn pengguna-btn-cancel"
                            >
                                <svg aria-hidden="true" viewBox="0 0 24 24"
                                    width="18" height="18" fill="none"
                                    stroke="currentColor" stroke-width="1.7"
                                    stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>
                                </svg>

                                Hapus pilihan
                            </button>

                        </div>

                    @endif

                </section>

                <section class="uf-protection">

                    <h3>
                        <span class="uf-icon">
                            <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"
                                fill="none" stroke="currentColor" stroke-width="1.7"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6zM8 12l3 3 5-6"/>
                            </svg>
                        </span>

                        Perlindungan Berkas
                    </h3>

                    <p>
                        Berkas disimpan secara privat. Akses dan perubahan metadata
                        dicatat untuk keperluan audit internal.
                    </p>

                </section>

            </aside>

        </div>

        <footer class="uf-footer">

            <span>
                {{ $editing
                    ? 'Perubahan metadata dicatat dalam log aktivitas.'
                    : 'Pastikan informasi dan lampiran sudah benar.' }}
            </span>

            <a class="pengguna-btn pengguna-btn-cancel" href="{{ $back }}">
                Batal
            </a>

            <button
                class="pengguna-btn pengguna-btn-primary"
                type="submit"
                @if(!$editing && $kategori->isEmpty()) disabled @endif
            >
                <svg aria-hidden="true" viewBox="0 0 24 24"
                    width="18" height="18" fill="none"
                    stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round">
                    <path d="m5 12 4 4L19 6"/>
                </svg>

                {{ $editing ? 'Simpan Perubahan' : 'Simpan '.$kind }}
            </button>

        </footer>

    </form>
</div>
