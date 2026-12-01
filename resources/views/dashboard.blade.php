@extends('layouts.app')
@section('title', 'Beranda')

@section('content')
<div class="page-head">
    <div>
        <h1>Assalamu'alaikum, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
        <p class="muted">{{ \App\Support\TanggalIndonesia::denganHari(now()) }}</p>
    </div>
    <div class="actions">
        <a class="btn primary" href="{{ route('pengajuan.create') }}">+ Buat pengajuan</a>
        <a class="btn" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
    </div>
</div>

<div class="grid-3">
    <div class="card stat">
        <span class="muted">Draft belum diproses</span>
        <strong>{{ $jumlahDraft }}</strong>
    </div>
    <div class="card">
        <h3>Tanda tangan</h3>
        <ul class="plain">
            @foreach(config('bendahara.penandatangan') as $key => $info)
                <li>
                    <span @class(['dot', 'on' => $ttd[$key]])></span>
                    {{ $info['nama'] }}
                    @unless($ttd[$key])<small class="muted">— belum ada</small>@endunless
                </li>
            @endforeach
        </ul>
        <form method="post" action="{{ route('ttd.refresh') }}">
            @csrf
            <button class="btn small">Ambil ulang dari Drive</button>
        </form>
    </div>
    <div class="card">
        <h3>Pintasan</h3>
        <ul class="plain pintasan">
            <li><a href="{{ route('surat.create') }}">Buat Surat Permohonan Pencairan Dana →</a></li>
            <li><a href="{{ route('uang-saku.create') }}">Form Tarik Uang Saku dari kuitansi →</a></li>
            <li><a href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk →</a></li>
        </ul>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>Pengajuan terbaru</h3>
        <a href="{{ route('pengajuan.index') }}">Lihat semua →</a>
    </div>
    @include('pengajuan._table', ['list' => $terbaru])
</div>
@endsection
