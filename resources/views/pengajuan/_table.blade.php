@if($list->isEmpty())
    <p class="muted empty">Belum ada pengajuan.</p>
@else
<div class="table-wrap">
<table class="table meja-table">
    <thead>
    <tr>
        <th>Nomor</th>
        <th>Perihal</th>
        <th>Kode RKA</th>
        <th class="num">Nominal</th>
        <th class="num">Sisa RKA</th>
        <th><span class="sr-only">Aksi</span></th>
    </tr>
    </thead>
    <tbody>
    @foreach($list as $p)
        <tr onclick="location.href='{{ route('pengajuan.show', $p) }}'" class="clickable">
            <td class="mono nomor">
                <a href="{{ route('pengajuan.show', $p) }}">{{ $p->nomor ?? '—' }}</a>
                <small>{{ $p->tanggal->format('d/m/Y') }}</small>
            </td>
            <td>
                <strong>{{ $p->digunakan_untuk }}</strong>
                @switch($p->mode)
                    @case('uang_saku')<span class="badge">Uang saku</span>@break
                    @case('dari_pdf')<span class="badge">PDF masuk</span>@break
                    @case('tunjangan')<span class="badge info">Tunjangan</span>@break
                    @case('reimburse')<span class="badge info">Reimburse</span>@break
                    @case('tagihan')<span class="badge info">Nota Tagihan</span>@break
                @endswitch
                <div class="sub">{{ $p->bank }} a.n {{ $p->rekening_nama }} · {{ $p->sumber_dana }}</div>
            </td>
            <td class="mono kode">
                @if($p->isNonRka())
                    <span class="muted">Non RKA</span>
                @elseif($p->rka_kode)
                    {{ $p->rka_kode }}
                @else
                    <span class="muted">belum dipilih</span>
                @endif
            </td>
            <td class="num">{{ $p->totalRupiah() }}</td>
            <td @class(['num', 'neg' => $p->rka_sisa !== null && $p->rka_sisa < 0, 'pos' => $p->rka_sisa !== null && $p->rka_sisa >= 0, 'muted' => $p->rka_sisa === null])>
                {{ $p->rka_sisa === null ? '—' : \App\Support\Rupiah::format($p->rka_sisa) }}
            </td>
            <td class="aksi" onclick="event.stopPropagation()">
                <div class="aksi-baris">
                    @if($p->isProcessed())
                        <a class="btn-unduh" href="{{ route('pengajuan.pdf', [$p, 'unduh' => 1]) }}" title="Unduh PDF" aria-label="Unduh PDF {{ $p->digunakan_untuk }}">
                            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                        </a>
                    @else
                        <span class="belum-proses">Belum diproses</span>
                    @endif
                    @if($hapus ?? true)
                    <form method="post" action="{{ route('pengajuan.destroy', $p) }}"
                          onsubmit="return confirm('Hapus pengajuan &quot;{{ addslashes($p->digunakan_untuk) }}&quot; {{ $p->nomor ? '('.$p->nomor.')' : '' }} dari aplikasi?\n\nSheet Nomor Pengajuan dan RKA tidak ikut diubah.')">
                        @csrf @method('DELETE')
                        <input type="hidden" name="tetap" value="1">
                        <button class="hapus" title="Hapus pengajuan" aria-label="Hapus pengajuan {{ $p->digunakan_untuk }}">
                            <svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>
                        </button>
                    </form>
                    @endif
                </div>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
