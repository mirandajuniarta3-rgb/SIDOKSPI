@php
    $user = auth()->user();

    $role = strtolower(trim($user->role ?? ''));

    $dashboardRoute = match ($role) {
        'admin' => 'dashboard.admin',
        'staf_spi' => 'file-explorer.index',
        default => 'dashboard',
    };

    $isAdmin = $role === 'admin';
    $canManage = $user->canManageFiles();

    $nama = $user->nama_lengkap
        ?? $user->name
        ?? 'Pengguna SIDOKSPI';

    $jabatan = match ($role) {
        'admin' => 'Administrator',
        'staf_spi' => 'Staf SPI',
        'auditee' => 'Auditee',
        default => 'Pengguna',
    };

    $initials = collect(explode(' ', trim($nama)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_substr($part, 0, 1))
        ->implode('');

    $fileExplorerHref = Route::has('file-explorer.index')
        ? route('file-explorer.index')
        : '#';
@endphp

<script>
    try {

        if (
            window.innerWidth > 620 &&
            localStorage.getItem('sidokspi_sidebar_collapsed') === 'true'
        ) {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch (e) {}
</script>

<aside class="sidebar" aria-label="Navigasi utama">

    <div class="sidebar-brand-row">

        <a class="brand" href="{{ route($dashboardRoute) }}">

            <span class="brand-mark">
                <img
                    src="{{ asset('asset/img/logo-pdam.png') }}"
                    alt="Logo PDAM"
                    class="logo-pdam"
                >
            </span>

            <span class="brand-text">
                <span class="brand-name">SIDOKSPI</span>
            </span>

        </a>

        <button
            type="button"
            class="sidebar-desktop-toggle"
            id="sidebarDesktopToggle"
            aria-expanded="true"
            aria-controls="sidebarNavigation"
            aria-label="Tutup menu navigasi"
            title="Tutup atau buka menu navigasi"
        >
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
            >
                <path d="M4 6h16"/>
                <path d="M4 12h16"/>
                <path d="M4 18h16"/>
            </svg>
        </button>

        <button type="button" class="sidebar-hamburger" id="sidebarMenuToggle" aria-expanded="false" aria-controls="sidebarNavigation" aria-label="Buka menu navigasi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>
    </div>

    <div class="sidebar-navigation" id="sidebarNavigation">

        <nav aria-label="Menu navigasi">


            <p class="nav-label">MENU UTAMA</p>

            <ul class="nav-list">

                @if($isAdmin)
                <li>
                    <a
                        class="nav-link {{ request()->routeIs('dashboard', 'dashboard.admin', 'dashboard.staf', 'home') ? 'active' : '' }}"
                        href="{{ route($dashboardRoute) }}"
                        title="Dashboard"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="8" height="8" rx="2"/>
                            <rect x="13" y="3" width="8" height="5" rx="2"/>
                            <rect x="13" y="10" width="8" height="11" rx="2"/>
                            <rect x="3" y="13" width="8" height="8" rx="2"/>
                        </svg>
                        <span>Dashboard</span>
                    </a>
                </li>
                @endif

                <li>
                    <a
                        class="nav-link {{ request()->routeIs('file-explorer.*') ? 'active' : '' }}"
                        href="{{ $fileExplorerHref }}"
                        title="File Explorer"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7z"/>
                            <path d="M3 10h18"/>
                        </svg>
                        <span>File Explorer</span>
                    </a>
                </li>

                @if($canManage)
                <li>
                    <details
                        class="nav-dropdown"
                        {{ request()->routeIs('laporan.*') ? 'open' : '' }}
                    >
                        <summary class="nav-link nav-dropdown-toggle {{ request()->routeIs('laporan.*') ? 'active' : '' }}">

                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 20V4"/>
                                <path d="M4 20h17"/>
                                <rect x="7" y="12" width="3" height="5" rx="1"/>
                                <rect x="13" y="8" width="3" height="9" rx="1"/>
                                <rect x="19" y="4" width="3" height="13" rx="1"/>
                            </svg>

                            <span>Laporan</span>

                            <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m6 9 6 6 6-6"/>
                            </svg>

                        </summary>

                        <ul class="nav-sublist">

                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('laporan.dokumen') ? 'active' : '' }}"
                                    href="{{ route('laporan.dokumen') }}"
                                    title="Rekap Dokumen"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M5 3h10l4 4v14H5z"/>
                                        <path d="M14 3v5h5"/>
                                        <path d="M8 17v-3m4 3v-6m4 6v-4"/>
                                    </svg>
                                    <span>Rekap Dokumen</span>
                                </a>
                            </li>

                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('laporan.sk') ? 'active' : '' }}"
                                    href="{{ route('laporan.sk') }}"
                                    title="Rekap SK"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M4 19V5"/>
                                        <path d="M4 19h17"/>
                                        <path d="M8 15v-4m5 4V7m5 8V9"/>
                                    </svg>
                                    <span>Rekap Surat Keputusan</span>
                                </a>
                            </li>

                        </ul>
                    </details>
                </li>
                @endif

            </ul>


            <p class="nav-label">MASTER DATA</p>

            <ul class="nav-list">

                @if ($canManage)
                    <li>
                        <a
                            href="{{ route('kategori.index') }}"
                            class="nav-link {{ request()->routeIs('kategori.*') ? 'active' : '' }}"
                            title="Kelola Kategori"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 12 12 20l-9-9V4h7l10 8Z"/>
                                <circle cx="7.5" cy="8" r="1"/>
                            </svg>
                            <span>Kelola Kategori</span>
                        </a>
                    </li>
                @endif

                <li>
                    <details
                        class="nav-dropdown"
                        {{ request()->routeIs('dokumen.*') ? 'open' : '' }}
                    >
                        <summary class="nav-link nav-dropdown-toggle {{ request()->routeIs('dokumen.*') ? 'active' : '' }}">

                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 7h7l2 2h9v10H3z"/>
                                <path d="M3 7V5h7l2 2"/>
                            </svg>

                            <span>Kelola Dokumen</span>

                            <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m6 9 6 6 6-6"/>
                            </svg>

                        </summary>

                        <ul class="nav-sublist">

                            @if($canManage)
                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('dokumen.create') ? 'active' : '' }}"
                                    href="{{ route('dokumen.create') }}"
                                    title="Unggah Dokumen"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M6 3h9l5 5v13H6z"/>
                                        <path d="M14 3v6h6"/>
                                        <path d="M9 13h8M9 17h8"/>
                                    </svg>
                                    <span>Unggah Dokumen</span>
                                </a>
                            </li>
                            @endif

                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('dokumen.arsip') ? 'active' : '' }}"
                                    href="{{ route('dokumen.arsip') }}"
                                    title="Arsip Dokumen"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="4" width="18" height="5" rx="1"/>
                                        <path d="M5 9v11h14V9"/>
                                        <path d="M9 13h6"/>
                                    </svg>
                                    <span>Arsip Dokumen</span>
                                </a>
                            </li>

                        </ul>
                    </details>
                </li>

                <li>
                    <details
                        class="nav-dropdown"
                        {{ request()->routeIs('sk.*') ? 'open' : '' }}
                    >
                        <summary class="nav-link nav-dropdown-toggle {{ request()->routeIs('sk.*') ? 'active' : '' }}">

                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 3h12v18H6z"/>
                                <path d="M9 7h6M9 11h6M9 15h4"/>
                            </svg>

                            <span>Kelola SK</span>

                            <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m6 9 6 6 6-6"/>
                            </svg>

                        </summary>

                        <ul class="nav-sublist">

                            @if($canManage)
                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('sk.create') ? 'active' : '' }}"
                                    href="{{ route('sk.create') }}"
                                    title="Daftar SK"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="4" y="3" width="16" height="18" rx="2"/>
                                        <path d="M8 8h8M8 12h8M8 16h5"/>
                                    </svg>
                                    <span>Unggah SK</span>
                                </a>
                            </li>
                            @endif

                            <li>
                                <a
                                    class="nav-sublink {{ request()->routeIs('sk.arsip') ? 'active' : '' }}"
                                    href="{{ route('sk.arsip') }}"
                                    title="Arsip SK"
                                >
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M4 4h16v5H4z"/>
                                        <path d="M6 9v11h12V9"/>
                                        <path d="M9 13h6"/>
                                    </svg>
                                    <span>Arsip Surat Keputusan</span>
                                </a>
                            </li>

                        </ul>
                    </details>
                </li>

                @if ($isAdmin)
                    <li>
                        <a
                            href="{{ route('pengguna.index') }}"
                            class="nav-link {{ request()->routeIs('pengguna.*') ? 'active' : '' }}"
                            title="Kelola Pengguna"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="9" cy="8" r="4"/>
                                <path d="M2 21v-2a7 7 0 0 1 14 0v2"/>
                                <path d="M19 8a4 4 0 0 1 0 8"/>
                                <path d="M22 21v-2a7 7 0 0 0-3-5.7"/>
                            </svg>
                            <span>Kelola Pengguna</span>
                        </a>
                    </li>
                @endif

            </ul>


            @if ($user->canViewActivityLog())
                <p class="nav-label">LAINNYA</p>

                <ul class="nav-list">

                    <li>
                        <a
                            href="{{ route('log-aktivitas.index') }}"
                            class="nav-link {{ request()->routeIs('log-aktivitas.*') ? 'active' : '' }}"
                            title="Log Aktivitas"
                        >
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/>
                                <path d="M3 3v5h5"/>
                                <path d="M12 7v5l3 2"/>
                            </svg>
                            <span>Log Aktivitas</span>
                        </a>
                    </li>

                </ul>
            @endif

        </nav>

        <div class="sidebar-bottom">

            <details class="sidebar-account">

                <summary class="sidebar-account-trigger">

                    <span class="sidebar-account-avatar">
                        {{ mb_strtoupper($initials ?: 'U') }}
                    </span>

                    <span class="sidebar-account-info">
                        <strong>{{ $nama }}</strong>
                        <small>{{ $jabatan }}</small>
                    </span>

                    <svg
                        class="sidebar-account-chevron"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path d="m6 9 6 6 6-6"/>
                    </svg>

                </summary>

                <div class="sidebar-account-dropdown">

                    <a
                        href="{{ route('profil.index') }}"
                        class="sidebar-account-link"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21a8 8 0 0 1 16 0"/>
                        </svg>

                        <span>Profil Saya</span>
                    </a>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <button
                            type="submit"
                            class="sidebar-account-link sidebar-logout"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            >
                                <path d="M10 17l5-5-5-5"/>
                                <path d="M15 12H3"/>
                                <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/>
                            </svg>

                            <span>Logout</span>
                        </button>
                    </form>

                </div>

            </details>

        </div>

    </div>

</aside>
<div class="sidebar-mobile-overlay" aria-hidden="true"></div>

<script>
(function () {
    const desktopKey = 'sidokspi_sidebar_collapsed';
    const mobile = window.matchMedia('(max-width: 620px)');
    const desktopButton = document.getElementById('sidebarDesktopToggle');
    const mobileButton = document.getElementById('sidebarMenuToggle');
    const body = document.body;

    function sync() {
        const collapsed = body.classList.contains('sidebar-collapsed');
        const opened = body.classList.contains('sidebar-open');
        desktopButton?.setAttribute('aria-expanded', String(!collapsed));
        desktopButton?.setAttribute('aria-label', collapsed ? 'Buka menu navigasi' : 'Tutup menu navigasi');
        desktopButton?.setAttribute('title', collapsed ? 'Buka menu navigasi' : 'Tutup menu navigasi');
        mobileButton?.setAttribute('aria-expanded', String(opened));
        mobileButton?.setAttribute('aria-label', opened ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    }

    function closeMobile() {
        body.classList.remove('sidebar-open');
        sync();
    }

    desktopButton?.addEventListener('click', function () {
        if (mobile.matches) return;
        const collapsed = body.classList.toggle('sidebar-collapsed');
        try { localStorage.setItem(desktopKey, String(collapsed)); } catch (error) {}
        sync();
    });

    mobileButton?.addEventListener('click', function () {
        if (!mobile.matches) return;
        body.classList.toggle('sidebar-open');
        sync();
    });

    document.addEventListener('click', function (event) {
        if (!mobile.matches || !body.classList.contains('sidebar-open')) return;
        if (event.target.closest('.sidebar a') || !event.target.closest('.sidebar')) closeMobile();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && mobile.matches && body.classList.contains('sidebar-open')) {
            closeMobile();
            mobileButton?.focus();
        }
    });

    document.addEventListener('submit', function (event) {
        if ((event.target.getAttribute('action') || '').toLowerCase().includes('logout')) {
            try {
                localStorage.removeItem(desktopKey);
                localStorage.removeItem('sidokspi_sidebar_open');
            } catch (error) {}
        }
    });

    function resize() {
        closeMobile();
        if (mobile.matches) {
            body.classList.remove('sidebar-collapsed');
        } else {
            try { body.classList.toggle('sidebar-collapsed', localStorage.getItem(desktopKey) === 'true'); } catch (error) {}
        }
        sync();
    }

    if (mobile.addEventListener) mobile.addEventListener('change', resize);
    else mobile.addListener(resize);
    resize();
})();
</script>
