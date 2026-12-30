
@extends('layouts.app')

@section('title', 'Unggah SK - SIDOKSPI')
@section('active-menu', 'file-explorer')

@push('styles')
<link rel="stylesheet" href="{{ asset('asset/css/scanner-bridge.css') }}?v=8">
    <link rel="stylesheet" href="{{ asset('css/pengguna.css') }}">
    <link rel="stylesheet" href="{{ asset('css/file-form.css') }}?v=3">
@endpush

@push('scripts')
    <script src="{{ asset('asset/js/category-picker.js') }}" defer></script>
    <script src="{{ asset('asset/js/document-upload.js') }}?v=physical9" defer></script>
    <script src="{{ asset('js/file-form.js') }}" defer></script>
@endpush

@section('content')
    @include('partials.file-form', [
        'isSk' => true,
        'editing' => false,
        'record' => null
    ])
@endsection
