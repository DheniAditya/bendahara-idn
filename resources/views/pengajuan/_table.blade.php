@if($list->isEmpty())
    <p class="muted empty">Belum ada pengajuan.</p>
@else
<div class="table-wrap">
<table class="table">
    <thead>
    <tr>
        <th>Tanggal</th>
        <th>Nomor</th>
        <th>Digunakan untuk</th>
        <th>Rekening</th>
        <th class="num">Total</th>
        <th>Sumber</th>
        <th>Status</th>
    </tr>
    </thead>
    <tbody>
    @foreach($list as $p)
        <tr onclick="location.href='{{ route('pengajuan.show', $p) }}'" class="clickable">
            <td>{{ $p->tanggal->format('d/m/Y') }}</td>
            <td class="mono">{{ $p->nomor ?? '—' }}</td>
            <td>{{ $p->digunakan_untuk }} @if($p->mode === 'uang_saku')<span class="badge">Uang saku</span>@elseif($p->mode === 'dari_pdf')<span class="badge">PDF masuk</span>@endif</td>
            <td>{{ $p->bank }} a.n {{ $p->rekening_nama }}</td>
            <td class="num">{{ $p->totalRupiah() }}</td>
            <td>{{ $p->sumber_dana }}</td>
            <td>
                @if($p->isProcessed())
                    <span class="badge ok">Diproses</span>
                @elseif($p->processed_sheet_at)
                    <span class="badge warn">RKA belum</span>
                @else
                    <span class="badge">Draft</span>
                @endif
                @if($p->rka_status === 'melebihi')<span class="badge err">Melebihi RKA</span>@endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
