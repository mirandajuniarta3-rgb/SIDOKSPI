@php
    $prefix = $isSk ? 'sk' : 'dokumen';
    $kind = $isSk ? 'Surat Keputusan' : 'Dokumen';
    $category = $record->kategori;
    $back = $record->status === 'arsip' ? route($prefix.'.arsip') : route('file-explorer.index', $category ? ['kategori'=>$category->parent_id ?? $category->id,'subkategori'=>$category->parent_id ? $category->id : null] : []);
    $extension = strtoupper(pathinfo($record->nama_file ?? '', PATHINFO_EXTENSION));
    $canManage = auth()->user()?->canManageFiles();
    $isAdmin = strtolower(trim(auth()->user()?->role ?? '')) === 'admin';
    $hasPreview = $record->file_available && in_array($extension, ['PDF', 'DOCX', 'XLSX'], true) && (!$isSk || Route::has('sk.preview'));
    $metadata = [
        'Nomor'=>$isSk ? $record->nomor_sk : $record->nomor_dokumen,
        'Judul'=>$record->judul,
        'Jenis Berkas'=>$kind,
        'Kategori'=>$category?->parent?->nama_kategori ?? $category?->nama_kategori,
        'Subkategori'=>$category?->parent_id ? $category->nama_kategori : '-',
        'Kode Kategori'=>$category?->kode_kategori,
        'Tahun'=>$record->tahun,
        'Tanggal'=>($isSk ? $record->tanggal_penetapan : $record->tanggal_dokumen)?->locale('id')->translatedFormat('d F Y'),
        'Status'=>ucfirst($record->status),
        'Nama Lampiran'=>$record->nama_file,
        'Format'=>$extension,
        'MIME Type'=>$record->mime_type,
        'Ukuran'=>$record->ukuran_kb !== null ? number_format($record->ukuran_kb,0,',','.') .' KB' : '-',
        'Penyimpanan'=>$record->isGoogleDriveStorage() ? 'Google Drive' : 'Lokal',
        'Pengunggah'=>$record->uploader?->nama_lengkap ?? $record->uploader?->name,
        'Tanggal Unggah'=>$record->created_at?->format('d/m/Y H:i'),
        'Terakhir Diperbarui'=>$record->updated_at?->format('d/m/Y H:i'),
    ];
    if ($isSk) $metadata += ['Tanggal Arsip'=>$record->archived_at?->format('d/m/Y H:i')];
    if (!$isSk) $metadata += ['Bidang'=>$record->bidang,'Kerahasiaan'=>$record->tingkat_kerahasiaan,'Tanggal Arsip'=>$record->archived_at?->format('d/m/Y H:i'),'Retensi'=>$record->retensi_tahun !== null ? $record->retensi_tahun.' tahun' : '-'];
@endphp
<div class="pengguna-page unified-detail">
    <header class="pengguna-header"><div><div class="pengguna-eyebrow">FILE EXPLORER / DETAIL BERKAS</div><h2>Detail {{ $kind }}</h2><p>{{ $record->judul }}</p></div>
    </header>
    <div class="ud-layout">
        <section class="pengguna-panel sid-detail-preview" id="sid-detail-preview">
            <div class="pengguna-panel-heading sid-detail-preview-heading">
                <div class="sid-detail-preview-title">
                    <h3><span class="ud-icon"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/></svg></span> Pratinjau Berkas</h3>
                    <p>{{ $record->nama_file }}</p>
                </div>
                <div class="sid-detail-preview-tools">
                    <span class="ud-format">{{ $extension ?: 'FILE' }}</span>
                    @if($hasPreview)
                        <button type="button" id="sid-detail-fullscreen" class="sid-detail-fullscreen" aria-pressed="false" aria-controls="sid-detail-preview">
                            <svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H3v5M16 3h5v5M3 16v5h5M21 16v5h-5"/></svg>
                            <span id="sid-detail-fullscreen-label">Layar Penuh</span>
                        </button>
                    @endif
                </div>
            </div>
            @if($hasPreview)
                <div class="ud-frame"><iframe class="ud-preview" title="Pratinjau {{ $extension }}" src="{{ route($prefix.'.preview',$record) }}" allowfullscreen></iframe></div>
            @else
                <div class="ud-placeholder">{{ $record->file_available ? 'Pratinjau belum tersedia untuk berkas ini. Gunakan tombol Unduh Berkas.' : 'Berkas tidak tersedia.' }}</div>
            @endif
        </section>
        <div class="ud-side">
            <section class="pengguna-panel sid-meta-pro">
                <div class="pengguna-panel-heading"><h3>Informasi Berkas</h3><p>Identitas dan klasifikasi dokumen</p></div>
                <div class="smp-body">
                    <div class="smp-file">
                        <div class="smp-file-icon smp-{{ in_array($extension, ['PDF','DOC','DOCX','XLS','XLSX']) ? strtolower($extension) : 'other' }}"><svg viewBox="0 0 32 38" width="32" height="38" fill="none" aria-hidden="true"><path d="M5 1h15l10 10v25H5zM20 1v10h10" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M10 16h14M10 20h14" stroke="currentColor" stroke-width="1.5"/></svg><span>{{ $extension ?: 'FILE' }}</span></div>
                        <div class="smp-file-info"><strong>{{ $record->nama_file ?: $record->judul }}</strong><small>{{ $metadata['Ukuran'] }} &middot; {{ $metadata['Penyimpanan'] }}</small><span class="smp-status {{ $record->status === 'aktif' ? 'smp-active' : 'smp-archive' }}">{{ ucfirst($record->status) }}</span></div>
                    </div>
                    <div class="smp-group"><h4>Identitas dokumen</h4><dl class="smp-grid smp-identity">
                        @foreach(['Nomor','Judul','Jenis Berkas','Tanggal','Tahun'] as $label)
                            <div class="{{ $label === 'Judul' ? 'smp-wide' : '' }}"><dt>{{ $label }}</dt><dd>{{ filled($metadata[$label]) ? $metadata[$label] : '-' }}</dd></div>
                        @endforeach
                    </dl></div>
                    <div class="smp-group"><h4>Klasifikasi berkas</h4><div class="smp-path"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 5h7l2 3h9v12H3z"/></svg><span>{{ $metadata['Kategori'] ?: '-' }}</span>@if($category?->parent_id)<span aria-hidden="true">›</span><span>{{ $metadata['Subkategori'] }}</span>@endif</div><dl class="smp-grid">
                        @foreach(['Bidang','Kerahasiaan','Tanggal Arsip','Retensi'] as $label)
                            @if(filled($metadata[$label] ?? null) && $metadata[$label] !== '-')<div><dt>{{ $label }}</dt><dd>{{ ucfirst($metadata[$label]) }}</dd></div>@endif
                        @endforeach
                    </dl></div>
                    @if(filled($isSk ? $record->tentang : $record->deskripsi))<div class="smp-group"><h4>{{ $isSk ? 'Tentang / Perihal' : 'Deskripsi' }}</h4><p class="smp-description">{{ $isSk ? $record->tentang : $record->deskripsi }}</p></div>@endif
                    <div class="smp-group"><h4>Riwayat berkas</h4><div class="smp-person"><span class="smp-avatar">{{ mb_strtoupper(mb_substr($metadata['Pengunggah'] ?: '?', 0, 1)) }}</span><div><strong>{{ $metadata['Pengunggah'] ?: '-' }}</strong><small>Pengunggah berkas</small></div></div><dl class="smp-grid smp-history"><div><dt>Diunggah</dt><dd>{{ $record->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB</dd></div><div><dt>Terakhir diperbarui</dt><dd>{{ $record->updated_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') ?? '-' }} WIB</dd></div></dl></div>
                    <details class="smp-technical"><summary>Informasi teknis</summary><dl class="smp-grid">@foreach(['Format','MIME Type','Kode Kategori','Penyimpanan'] as $label)<div><dt>{{ $label }}</dt><dd>{{ $metadata[$label] ?: '-' }}</dd></div>@endforeach</dl></details>
                </div>
                @if($record->file_available || ($canManage && $record->status === 'aktif') || $record->status === 'arsip')
                <div class="ud-actions sid-metadata-actions">
                    @if($record->file_available)<a class="pengguna-btn pengguna-btn-primary sid-detail-download" href="{{ route($prefix.'.download',$record) }}"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg> Unduh Berkas</a>@endif
                    @include('partials.file-actions', ['fileId' => $record->id, 'fileStatus' => $record->status, 'showLabels' => true, 'fileLabel' => $record->judul])
                </div>
                @endif
            </section>
            @if($isAdmin)
            <section class="pengguna-panel"><div class="pengguna-panel-heading"><h3><span class="ud-icon"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6zM8 12l3 3 5-6"/></svg></span> Integritas &amp; Audit</h3></div><div class="ud-audit"><strong>Checksum SHA-256</strong><code>{{ $fileChecksum ?? $record->checksum_sha256 ?? 'Tidak tersedia' }}</code>@unless($isSk)<p>Unduhan terakhir: {{ isset($lastDownload) ? $lastDownload->created_at?->format('d/m/Y H:i') : 'Belum tercatat' }}</p>@endunless
                @if(auth()->user()?->canViewActivityLog())<a href="{{ route('log-aktivitas.index') }}">Lihat Log Aktivitas</a>@endif</div></section>
            @endif
        </div>
    </div>
</div>
