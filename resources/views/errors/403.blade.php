@extends('errors.layout')

@section('code', '403')
@section('title', 'Akses Ditolak')
@section('message', 'Anda tidak memiliki hak akses peran untuk membuka halaman atau berkas ini. Silakan hubungi Super Admin satuan kerja bila Anda memerlukan kewenangan tambahan.')
@section('action')
    @auth
        <a class="btn" href="{{ route('admin.dashboard') }}">Kembali ke Dashboard</a>
    @else
        <a class="btn" href="{{ url('/') }}">Kembali ke Beranda</a>
    @endauth
@endsection

