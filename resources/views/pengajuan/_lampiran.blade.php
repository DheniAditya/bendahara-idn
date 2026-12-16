{{--
    Input lampiran yang digabung di belakang form pengajuan.
    Variabel: $p (opsional, Pengajuan yang sudah ada), $judul (opsional), $catatan (opsional), $nama (opsional, default "lampiran").
--}}
@php($nama = $nama ?? 'lampiran')
<label class="field lampiran-field"><span>{{ $judul ?? 'Lampiran' }} <small class="muted">(opsional · PDF/JPG/PNG, boleh beberapa)</small></span>
    <input type="file" name="{{ $nama }}[]" multiple accept="application/pdf,image/png,image/jpeg">
    <small class="muted">{{ $catatan ?? 'Digabung di belakang form pengajuan, sesuai urutan unggah.' }}</small>
</label>
@if(isset($p) && $p->exists && $p->lampiran_files)
    <ul class="plain files">
        @foreach($p->lampiran_files as $i => $f)
            <li>
                <a href="{{ route('pengajuan.berkas', [$p, 'lampiran', $i]) }}" target="_blank">{{ $f['name'] }}</a>
                <label class="muted"><input type="checkbox" name="hapus_lampiran[]" value="{{ $i }}"> hapus</label>
            </li>
        @endforeach
    </ul>
@endif
