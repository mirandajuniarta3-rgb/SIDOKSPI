@php
    $prefix = $isSk ? 'sk' : 'dokumen';
    $kind = $isSk ? 'Surat Keputusan' : 'Dokumen';
    $category = $record->kategori;
    $back = $record->status === 'arsip' ? route($prefix.'.arsip') : route('file-explorer.index', $category ? ['kategori'=>$category->parent_id ?? $category->id,'subkategori'=>$category->parent_id ? $category->id : null] : []);
    $extension = strtoupper(pathinfo($record->nama_file ?? '', PATHINFO_EXTENSION));
    $admin = auth()->user()?->role === 'admin';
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
    if (!$isSk) $metadata += ['Bidang'=>$record->bidang,'Kerahasiaan'=>$record->tingkat_kerahasiaan,'Tanggal Arsip'=>$record->archived_at?->format('d/m/Y H:i'),'Retensi'=>$record->retensi_tahun !== null ? $record->retensi_tahun.' tahun' : '-'];
@endphp
<div class="pengguna-page unified-detail">
    <header class="pengguna-header"><div><div class="pengguna-eyebrow">FILE EXPLORER / DETAIL BERKAS</div><h2>Detail {{ $kind }}</h2><p>{{ $record->judul }}</p></div>
    <div class="ud-actions">
        @if(in_array($record->status,['draft','final'],true))<a class="pengguna-btn pengguna-btn-cancel" href="{{ route($prefix.'.edit',$record) }}"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5 4 4M4 20l4-1L20 7l-4-4L4 15z"/></svg> Edit</a>@endif
        @if($record->file_available)<a class="pengguna-btn pengguna-btn-primary" href="{{ route($prefix.'.download',$record) }}"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/></svg> Unduh Berkas</a>@endif
        @if($admin)
            @if($record->status !== 'arsip')<form method="POST" action="{{ route($isSk ? 'sk.simpanArsip' : 'dokumen.archive',$record) }}" onsubmit="return confirm('Arsipkan berkas ini?')">@csrf<button class="pengguna-btn pengguna-btn-cancel"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="5" rx="1"/><path d="M5 8v13h14V8M9 12h6"/></svg> Arsipkan</button></form>
            @elseif(!$isSk)<form method="POST" action="{{ route('dokumen.restore',$record) }}">@csrf<button class="pengguna-btn pengguna-btn-cancel">Pulihkan</button></form>@endif
        @endif
        @unless($isSk)<form method="POST" action="{{ route('dokumen.destroy',$record) }}" onsubmit="return confirm('Hapus dokumen secara permanen?')">@csrf @method('DELETE')<button class="pengguna-btn ud-danger"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg> Hapus</button></form>@endunless
    </div></header>
    <div class="ud-layout">
        <section class="pengguna-panel"><div class="pengguna-panel-heading"><h3><span class="ud-icon"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/></svg></span> Pratinjau Berkas <span class="ud-format">{{ $extension ?: 'FILE' }}</span></h3><p>{{ $record->nama_file }}</p></div>
            @if($record->file_available && $extension==='PDF' && (!$isSk || Route::has('sk.preview')))<div class="ud-frame"><iframe class="ud-preview" title="Pratinjau PDF" src="{{ route($prefix.'.preview',$record) }}"></iframe></div>
            @else<div class="ud-placeholder">{{ $record->file_available ? 'Pratinjau belum tersedia untuk berkas ini. Gunakan tombol Unduh Berkas.' : 'Berkas tidak tersedia.' }}</div>@endif
        </section>
        <div class="ud-side">
            <section class="pengguna-panel"><div class="pengguna-panel-heading"><h3><span class="ud-icon"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6m-6 4h6"/></svg></span> Informasi &amp; Metadata</h3><p>Identitas dan klasifikasi berkas</p></div><dl class="ud-meta">@foreach($metadata as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ filled($value) ? $value : '-' }}</dd></div>@endforeach<div class="ud-wide"><dt>{{ $isSk ? 'Tentang / Perihal' : 'Deskripsi' }}</dt><dd>{{ ($isSk ? $record->tentang : $record->deskripsi) ?: '-' }}</dd></div></dl></section>
            <section class="pengguna-panel"><div class="pengguna-panel-heading"><h3><span class="ud-icon"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6zM8 12l3 3 5-6"/></svg></span> Integritas &amp; Audit</h3></div><div class="ud-audit"><strong>Checksum SHA-256</strong><code>{{ $fileChecksum ?? $record->checksum_sha256 ?? 'Tidak tersedia' }}</code>@unless($isSk)<p>Unduhan terakhir: {{ isset($lastDownload) ? $lastDownload->created_at?->format('d/m/Y H:i') : 'Belum tercatat' }}</p>@endunless<a href="{{ route('log-aktivitas.index') }}">Lihat Log Aktivitas</a></div></section>
        </div>
    </div>
</div>
