
@php
    $columns = [
        'created_at' => 'Waktu (Tanggal)',
        'pengguna' => 'Pengguna',
        'aksi' => 'Aksi',
        'referensi' => 'Objek & Referensi',
        'ip_address' => 'Alamat IP',
    ];
@endphp

<div class="log-table-head">
    <div>
        <h3>Daftar Jejak Audit Sistem</h3>
        <p>Riwayat aktivitas yang tercatat dalam sistem SIDOKSPI.</p>
    </div>

    <div class="log-table-count">
        Total {{ number_format($aktivitas->total(), 0, ',', '.') }} aktivitas
    </div>
</div>

<div class="log-table-wrap">
    <table class="log-table">
        <thead>
            <tr>
                <th class="log-col-number">No.</th>

                @foreach ($columns as $column => $label)
                    @php
                        $isActive = $sort === $column;

                        $nextDirection = $isActive && $direction === 'asc'
                            ? 'desc'
                            : 'asc';

                        $sortUrl = route(
                            'log-aktivitas.index',
                            array_merge(
                                request()->except(['page', 'sort', 'direction']),
                                [
                                    'sort' => $column,
                                    'direction' => $nextDirection,
                                ]
                            )
                        );
                    @endphp

                    <th aria-sort="{{ $isActive
                        ? ($direction === 'asc' ? 'ascending' : 'descending')
                        : 'none' }}">
                        <a href="{{ $sortUrl }}"
                           class="log-sort-link {{ $isActive ? 'is-active' : '' }}"
                           data-sort="{{ $column }}"
                           data-direction="{{ $nextDirection }}">

                            <span>{{ $label }}</span>

                            @if ($isActive)
                                @if ($direction === 'asc')
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="2"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <path d="M12 19V5M6 11l6-6 6 6"/>
                                    </svg>
                                @else
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="2"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">
                                        <path d="M12 5v14M6 13l6 6 6-6"/>
                                    </svg>
                                @endif
                            @else
                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.7"
                                     stroke-linecap="round"
                                     stroke-linejoin="round"
                                     aria-hidden="true">
                                    <path d="M8 17V4M4 8l4-4 4 4"/>
                                    <path d="M16 7v13M12 16l4 4 4-4"/>
                                </svg>
                            @endif
                        </a>
                    </th>
                @endforeach
            </tr>
        </thead>

        <tbody>
            @forelse ($aktivitas as $log)
                @php
                    $action = strtolower(trim($log->aksi ?? ''));

                    /*
                     * Pemetaan warna badge berdasarkan jenis aktivitas.
                     */
                    $actionClass = match (true) {
                        str_contains($action, 'hapus'),
                        str_contains($action, 'delete'),
                        str_contains($action, 'destroy')
                            => 'badge-hapus',

                        str_contains($action, 'tambah'),
                        str_contains($action, 'create'),
                        str_contains($action, 'store'),
                        str_contains($action, 'upload'),
                        str_contains($action, 'unggah'),
                        str_contains($action, 'restore')
                            => 'badge-tambah',

                        str_contains($action, 'edit'),
                        str_contains($action, 'update'),
                        str_contains($action, 'ubah'),
                        str_contains($action, 'arsip'),
                        str_contains($action, 'archive')
                            => 'badge-edit',

                        str_contains($action, 'lihat'),
                        str_contains($action, 'detail'),
                        str_contains($action, 'view'),
                        str_contains($action, 'show'),
                        str_contains($action, 'download')
                            => 'badge-lihat',

                        default => 'badge-default',
                    };

                    $actionLabel = ucfirst(str_replace('_', ' ', $log->aksi));
                @endphp

                <tr>
                    <td class="log-number">
                        {{ $aktivitas->firstItem() + $loop->index }}
                    </td>

                    <td>
                        <div class="log-date-main">
                            {{ $log->created_at
                                ? $log->created_at->format('d M Y')
                                : '-' }}
                        </div>

                        <div class="log-date-time">
                            {{ $log->created_at
                                ? $log->created_at->format('H:i:s')
                                : '-' }}
                        </div>
                    </td>

                    <td>
                        <div class="log-user">
                            <div class="log-avatar">
                                {{ mb_substr($log->user->nama_lengkap ?? '?', 0, 1) }}
                            </div>

                            <div class="log-user-info">
                                <div class="log-user-name">
                                    {{ $log->user->nama_lengkap
                                        ?? 'Pengguna tidak ditemukan' }}
                                </div>

                                <div class="log-user-email">
                                    {{ $log->user->email ?? '-' }}
                                </div>
                            </div>
                        </div>
                    </td>

                    {{-- BADGE AKSI --}}
                    <td>
                        <span class="log-action {{ $actionClass }}">
                            <span class="log-action-dot"></span>
                            {{ $actionLabel }}
                        </span>
                    </td>

                    <td>
                        @if ($log->dokumen_id)
                            <span class="log-reference">
                                Dokumen #{{ $log->dokumen_id }}
                            </span>
                        @elseif ($log->sk_id)
                            <span class="log-reference">
                                Surat Keputusan #{{ $log->sk_id }}
                            </span>
                        @else
                            <span class="log-muted">-</span>
                        @endif
                    </td>

                    <td>
                        <span class="log-ip">
                            {{ $log->ip_address ?? '-' }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="log-empty">
                        <div class="log-empty-content">
                            <div class="log-empty-icon">
                                <svg viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.5"
                                     stroke-linecap="round"
                                     stroke-linejoin="round"
                                     aria-hidden="true">
                                    <circle cx="11" cy="11" r="7"/>
                                    <path d="m16 16 4 4M8 11h6"/>
                                </svg>
                            </div>

                            <strong>Tidak ada aktivitas ditemukan</strong>

                            <span>
                                Belum ada aktivitas yang sesuai dengan pencarian.
                            </span>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="log-pagination">
    <div class="log-pagination-info">
        Menampilkan {{ $aktivitas->firstItem() ?? 0 }}
        sampai {{ $aktivitas->lastItem() ?? 0 }}
        dari {{ $aktivitas->total() }} aktivitas
    </div>

    <div class="log-pagination-links">
        {{ $aktivitas->links() }}
    </div>
</div>
