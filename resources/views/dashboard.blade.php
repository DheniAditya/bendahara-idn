@extends('layouts.app')
@section('title', 'Beranda')

@section('hero')
    <div class="hero-row">
        <div>
            <p class="kicker">{{ \App\Support\TanggalIndonesia::denganHari(now()) }}</p>
            <h1 class="hero-title">Assalamu'alaikum, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</h1>
            <p class="lead">Proses pengajuan dana: nomor FPA, RKA, dan form PDF langsung dari sini.</p>
        </div>
        <div class="hero-actions">
            <a class="btn primary" href="{{ route('pengajuan.create') }}">+ Buat pengajuan</a>
            <a class="btn glass" href="{{ route('pengajuan.create', ['mode' => 'dari_pdf']) }}">Proses form PDF masuk</a>
        </div>
    </div>
@endsection

@section('content')
<div class="grid-3">
    <div class="card stat">
        <span class="stat-label">Draft belum diproses</span>
        <span class="stat-num">{{ $jumlahDraft }}</span>
        <p class="hint">Pengajuan yang belum ditulis ke sheet Nomor Pengajuan.</p>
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
            <button class="btn light small">Ambil ulang dari Drive</button>
        </form>
    </div>
    <div class="card">
        <h3>Tahapan aplikasi</h3>
        <ol class="stepper vertical">
            <li class="active"><span class="num-dot">1</span><span>Pengajuan</span></li>
            <li><span class="num-dot">2</span><span>Surat Pencairan</span></li>
            <li><span class="num-dot">3</span><span>Uang Saku</span></li>
        </ol>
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
