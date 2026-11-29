@extends('layouts.app')
@section('title', 'Masuk')

@section('content')
<div class="login-card card">
    <div class="brand-mark big"><img src="{{ asset('img/logo-idn.png') }}" alt="IDN"></div>
    <h1>Aplikasi Bendahara</h1>
    <p class="muted">IDN Boarding School Solo</p>

    @if($configured)
        <a class="btn primary block" href="{{ route('auth.google') }}">Masuk dengan Google</a>
        <p class="hint">Gunakan akun <strong>{{ implode(' / ', $allowed) }}</strong>. Saat pertama login, izinkan akses Google Sheets dan Drive supaya aplikasi bisa membaca dan menulis sheet Nomor Pengajuan dan RKA.</p>
    @else
        <div class="flash warn">
            <strong>Google OAuth belum diatur.</strong>
            Isi <code>GOOGLE_CLIENT_ID</code> dan <code>GOOGLE_CLIENT_SECRET</code> di file <code>.env</code>, lalu muat ulang halaman ini. Langkahnya ada di README.
        </div>
    @endif
</div>
@endsection
