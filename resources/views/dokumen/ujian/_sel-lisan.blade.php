@php
    $daftar = $giliran[$k->id] ?? collect();
    // Baris dirapatkan bila mata uji banyak supaya tabel tetap di dalam kartu.
    $rapat = $daftar->count() > ($tinggi > 100 ? 14 : 6);
@endphp
@include('dokumen.ujian._pita', ['judulPita' => 'KARTU GILIRAN LISAN'])
<div class="p kecil" style="left: 3.5mm; top: 13.8mm; width: {{ $lebar - 7 }}mm; white-space: nowrap">{{ \Illuminate\Support\Str::limit($event->nama, 82) }}</div>
<div class="p" style="left: 3.5mm; top: 17.2mm; width: {{ $lebar - 7 }}mm; font-size: {{ mb_strlen($k->santri->nama) > 40 ? 7 : 9 }}pt; font-weight: bold; line-height: 1; white-space: nowrap">{{ \Illuminate\Support\Str::limit($k->santri->nama, 58) }}</div>
<div class="p" style="left: 3.5mm; top: 21.4mm; width: {{ $lebar - 7 }}mm; font-size: 7.4pt; line-height: 1"><span class="kode" style="font-weight: bold; color: #0B5D4B">{{ $k->no_peserta }}</span> · {{ $k->kelas->nama }}</div>
<table class="p nilai" style="left: 3.5mm; top: 25.6mm; width: {{ $lebar - 7 }}mm; font-size: {{ $rapat ? 5.8 : ($tinggi > 100 ? 8.4 : 7) }}pt">
    <thead><tr><th style="width: 28mm">Hari · jam</th><th style="width: 13mm">Pos</th><th>Mata uji</th><th style="width: 10mm">Urut</th></tr></thead>
    <tbody>
        @forelse ($daftar as $g)
            <tr class="{{ $loop->even ? 'zebra' : '' }}">
                @foreach ([['n', $g->majelis->tanggal->translatedFormat('D d/m').' · '.($g->jam_rencana ?? $g->majelis->mulai)->format('H.i')], ['n kode', $g->majelis->pos->kode], ['', \Illuminate\Support\Str::limit($g->majelis->pos->mapel->nama, 30)], ['n', $g->nomor]] as [$kelas, $sel])
                    <td class="{{ $kelas }}" style="padding: {{ $rapat ? 1 : ($tinggi > 100 ? 5 : 2.4) }}px 4px">{{ $sel }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="4" class="n">Giliran belum disusun</td></tr>
        @endforelse
    </tbody>
</table>
