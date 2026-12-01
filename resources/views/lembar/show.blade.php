@extends('layouts.app')
@section('title', $judul)

@section('content')
<div class="page-head">
    <div style="max-width: 640px">
        <p class="muted mono">GOOGLE SHEETS</p>
        <h1>{{ $judul }}</h1>
        <p class="muted">{{ $keterangan }}</p>
    </div>
    <div class="actions">
        @if($tab)
        <form method="get" class="search-box" role="search">
            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <label class="sr-only" for="cari-lembar">Cari di sheet</label>
            <input id="cari-lembar" type="search" name="q" value="{{ $q }}" placeholder="Cari di tab {{ $tab }}…">
            <input type="hidden" name="tab" value="{{ $tab }}">
        </form>
        @endif
        <a class="btn" href="{{ $link }}" target="_blank" rel="noopener">Buka di Google Sheets ↗</a>
    </div>
</div>

@if($belumLogin)
    <div class="flash warn">Akun Google belum terhubung. <a href="{{ route('login') }}">Masuk ulang dengan Google</a> untuk membaca sheet.</div>
@elseif($error)
    <div class="flash err"><strong>Sheet gagal dibaca.</strong> {{ $error }}</div>
@else
<section class="card flush">
    <div class="card-bar">
        @if(count($tabs) > 1)
        <nav class="tabs" aria-label="Tab sheet">
            @foreach($tabs as $t)
                <a href="{{ route($rute, ['tab' => $t]) }}" @class(['active' => $t === $tab]) @if($t === $tab) aria-current="page" @endif>{{ $t }}</a>
            @endforeach
        </nav>
        @else
        <h3 style="margin: 0; font-size: 15px">{{ $tab }}</h3>
        @endif
        <span class="small muted">
            {{ $total }} baris{{ $q !== '' ? ' cocok dengan "'.$q.'"' : '' }}
            @if($terpotong) · ditampilkan {{ count($baris) }} pertama @endif
        </span>
    </div>
    @if($judulAtas)
        <div class="lembar-judul">@foreach($judulAtas as $j)<div>{{ $j }}</div>@endforeach</div>
    @endif
    @if(empty($baris))
        <p class="muted empty">{{ $q !== '' ? 'Tidak ada baris yang cocok.' : 'Tab ini kosong.' }}</p>
    @else
    <div class="table-wrap lembar-wrap">
        <table class="table lembar">
            <thead>
            <tr>
                <th class="no">#</th>
                @foreach($header as $h)<th>{{ $h }}</th>@endforeach
            </tr>
            </thead>
            <tbody>
            @foreach($baris as $b)
                <tr>
                    <td class="no">{{ $b['no'] }}</td>
                    @foreach($b['sel'] as $c)
                        <td @class(['angka' => preg_match('/^-?\(?(Rp\s?)?-?[\d.,]+\)?$/', trim($c)) && trim($c) !== '', 'panjang' => mb_strlen($c) > 40])>{{ $c }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endif
@endsection
