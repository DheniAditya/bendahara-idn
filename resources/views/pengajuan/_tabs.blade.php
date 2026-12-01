{{-- Saringan status pengajuan. $rute: nama route tujuan; $filter: status aktif; $extra: query lain (mis. q). --}}
@php($hitung = $antrean->hitung())
<nav class="tabs" aria-label="Saring status">
    @foreach(\App\Services\Beranda\Antrean::STATUS as $key => $label)
        <a href="{{ route($rute, array_filter(($extra ?? []) + ['status' => $key === 'semua' ? null : $key])) }}"
           @class(['active' => $filter === $key]) @if($filter === $key) aria-current="page" @endif>
            {{ $label }}
            @if($key === 'perlu' && $hitung['perlu'])<span class="n">{{ $hitung['perlu'] }}</span>@endif
            @if($key === 'siap' && $hitung['siap'])<span class="n">{{ $hitung['siap'] }}</span>@endif
        </a>
    @endforeach
</nav>
