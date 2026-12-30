
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f7ff">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'SIDOKSPI')</title>

    <link rel="icon" type="image/png" href="{{ asset('asset/img/logo-pdam.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('asset/img/logo-pdam.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('asset/img/logo-pdam.png') }}">

    <link rel="stylesheet" href="{{ asset('asset/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('asset/css/app2.css') }}">

    @stack('styles')

    <link rel="stylesheet" href="{{ asset('asset/css/layout.css') }}?v=15">
    <link rel="stylesheet" href="{{ asset('css/typography.css') }}?v=1">
    @if(request()->routeIs('file-explorer.*', 'dokumen.*', 'sk.*', 'kategori.*'))
        <link rel="stylesheet" href="{{ asset('asset/css/file-detail-actions.css') }}?v=2">
    @endif
</head>

<body class="@yield('body-class')">

    <div class="app-layout">

        @include('layouts.partials.sidebar', [
            'activeMenu' => trim($__env->yieldContent('active-menu')),
        ])

        <div class="main-area">

            <main class="page-content">

                @if(request()->routeIs('file-explorer.*', 'dokumen.*', 'sk.*', 'kategori.*'))
                    @foreach(['error','warning','success','info'] as $sidTone)
                        @if(session($sidTone))
                            <div class="sid-flash-fallback" data-sid-flash="{{ $sidTone }}" role="status">{{ session($sidTone) }}</div>
                        @endif
                    @endforeach
                    @if(request()->routeIs('kategori.*') && $errors->any() && !session('error'))
                        <div class="sid-flash-fallback" data-sid-flash="error" role="alert">{{ implode(' · ', $errors->all()) }}</div>
                    @endif
                @elseif(!request()->routeIs('pengguna.*'))

                    @if(session('success'))
                        <div class="notice" role="status">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="notice" role="alert">
                            {{ session('error') }}
                        </div>
                    @endif

                @endif

                @yield('content')

            </main>

        </div>

    </div>

    @if(request()->routeIs('file-explorer.*', 'dokumen.*', 'sk.*', 'kategori.*'))
        <script src="{{ asset('asset/js/sid-mutation-overlay.js') }}?v=1" defer></script>
        <script src="{{ asset('asset/js/file-detail-actions.js') }}?v=1" defer></script>
    @endif

    <script src="{{ asset('asset/js/page-transition.js') }}?v=1" defer></script>

    @stack('scripts')

</body>
</html>
