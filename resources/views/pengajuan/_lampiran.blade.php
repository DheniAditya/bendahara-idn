{{--
    Lampiran yang digabung di belakang form pengajuan: file (PDF/JPG/PNG) dan/atau link.
    Variabel: $p (opsional, Pengajuan yang sudah ada), $judul (opsional), $catatan (opsional),
    $nama (opsional, nama input file, default "lampiran"), $namaLink (opsional, default "lampiran_tautan").
--}}
@php
    $nama = $nama ?? 'lampiran';
    $namaLink = $namaLink ?? 'lampiran_tautan';
    $oldKey = trim(str_replace(['[', ']'], ['.', ''], $namaLink), '.');
@endphp
<div class="lampiran-blok">
    <label class="field lampiran-field"><span>{{ $judul ?? 'Lampiran' }} <small class="muted">(opsional · file PDF/JPG/PNG, boleh beberapa, bisa ditambah bertahap)</small></span>
        <input type="file" name="{{ $nama }}[]" multiple accept="application/pdf,image/png,image/jpeg">
        <small class="muted">{{ $catatan ?? 'Digabung di belakang form pengajuan, sesuai urutan unggah.' }}</small>
    </label>
    <label class="field lampiran-field"><span>Link lampiran <small class="muted">(opsional · satu link per baris)</small></span>
        <textarea name="{{ $namaLink }}" rows="2" placeholder="Nota Shopee | https://drive.google.com/file/d/...&#10;https://docs.google.com/spreadsheets/d/...">{{ old($oldKey) }}</textarea>
        @error($oldKey)<small class="error">{{ $message }}</small>@enderror
        <small class="muted">Boleh diberi judul: <code>Judul | https://…</code>. Link dicantumkan di halaman "Lampiran (Link)" di belakang form dan bisa diklik.</small>
    </label>
    @if(isset($p) && $p->exists && $p->lampiran_files)
        <ul class="plain files">
            @foreach($p->lampiran_files as $i => $f)
                @php($link = \App\Support\Lampiran::adalahLink($f))
                <li>
                    <span class="badge">{{ $link ? 'Link' : 'File' }}</span>
                    <a href="{{ $link ? $f['url'] : route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank" rel="noopener">{{ $f['name'] }}</a>
                    @if($link)<small class="muted">{{ \Illuminate\Support\Str::limit($f['url'], 60) }}</small>@endif
                    <label class="muted"><input type="checkbox" name="hapus_lampiran[]" value="{{ $i }}"> hapus</label>
                </li>
            @endforeach
        </ul>
    @endif
</div>
