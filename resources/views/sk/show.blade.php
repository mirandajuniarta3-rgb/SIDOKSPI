@extends('layouts.app')
@section('title', 'Detail Berkas - SIDOKSPI')
@section('active-menu', 'file-explorer')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/pengguna.css') }}">
<link rel="stylesheet" href="{{ asset('css/file-detail.css') }}?v=2">
@endpush
@section('content')
@include('partials.file-detail', ['record'=>$suratKeputusan, 'isSk'=>true])
@endsection
