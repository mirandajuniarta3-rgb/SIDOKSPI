@php
    $group = $actionGroup ?? 'all';
    $labels = $showLabels ?? false;
@endphp
@if(auth()->user()?->canManageFiles() && $fileStatus === 'aktif')
    @if(($showEdit ?? true) && $group !== 'archive')
        <a class="pengguna-action action-edit sid-file-action {{ $labels ? 'sid-file-action-labelled' : '' }}" href="{{ route($prefix.'.edit', $fileId) }}" title="Edit" aria-label="Edit">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m4 16-1 5 5-1L20 8l-4-4zM14 6l4 4"/></svg>
            @if($labels)<span>Edit</span>@endif
        </a>
    @endif
    @if($group !== 'regular')
        <form method="POST" action="{{ route($prefix === 'sk' ? 'sk.simpanArsip' : 'dokumen.archive', $fileId) }}" class="sid-file-action-form"
              data-confirm-kind="archive" data-file-label="{{ $fileLabel ?? '' }}"
              onsubmit="return confirm('Arsipkan berkas? Berkas tidak dapat diedit, dihapus, atau diaktifkan kembali setelah diarsipkan.')">
            @csrf
            <button type="submit" class="pengguna-action action-edit sid-file-action sid-action-archive {{ $labels ? 'sid-file-action-labelled' : '' }}" style="color:#98600d" title="Arsipkan" aria-label="Arsipkan">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="3" width="18" height="5" rx="1"/><path d="M5 8v13h14V8M9 12h6"/></svg>
                @if($labels)<span>Arsipkan</span>@endif
            </button>
        </form>
    @endif
    @if($group !== 'archive' && auth()->user()->canDeleteFiles())
        <form method="POST" action="{{ route($prefix.'.destroy', $fileId) }}" class="sid-file-action-form"
              data-confirm-kind="delete" data-file-label="{{ $fileLabel ?? '' }}"
              onsubmit="return confirm('Hapus berkas aktif ini? Metadata akan dihapus; file Google Drive dipindahkan ke Sampah dan file lokal dihapus.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="pengguna-action action-edit sid-file-action sid-action-delete {{ $labels ? 'sid-file-action-labelled' : '' }}" style="color:#b42318" title="Hapus" aria-label="Hapus">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/></svg>
                @if($labels)<span>Hapus</span>@endif
            </button>
        </form>
    @endif
@elseif($fileStatus === 'arsip' && $group !== 'archive')
    <span class="sid-file-locked" title="Arsip terkunci" aria-label="Arsip terkunci">Terkunci</span>
@endif
