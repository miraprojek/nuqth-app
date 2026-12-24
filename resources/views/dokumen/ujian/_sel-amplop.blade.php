@php $j = $k->jadwal; @endphp
@include('dokumen.ujian._pita', ['judulPita' => 'AMPLOP NASKAH UJIAN'])
<div class="p kecil" style="left: 3.5mm; top: 13.8mm; width: 92mm; white-space: nowrap">{{ \Illuminate\Support\Str::limit($event->nama, 84) }}</div>
<div class="p" style="left: 3.5mm; top: 17.6mm; width: 66mm; font-size: {{ mb_strlen($j->mapel->nama) > 24 ? 8.4 : 11 }}pt; font-weight: bold; line-height: 1.05">{{ \Illuminate\Support\Str::limit($j->mapel->nama, 52) }} · tk {{ $j->tingkat }}</div>
<table class="p rinci" style="left: 3.5mm; top: 26.4mm; width: 66mm">
    <tr><td class="l">Ruang</td><td><strong>{{ \Illuminate\Support\Str::limit($k->ruangSesi->ruang->nama, 36) }}</strong></td></tr>
    <tr><td class="l">Waktu</td><td>{{ $j->tanggal->translatedFormat('l, d M Y') }} · {{ $j->mulai->format('H.i') }}</td></tr>
    <tr><td class="l">Isi</td><td>Naskah {{ $k->jumlah_naskah }} · LJK {{ $k->jumlah_ljk }}</td></tr>
</table>
<div class="p kode" style="left: 3.5mm; top: 43.6mm; width: 66mm; font-size: {{ round(min(14, 66 * 2.835 / (0.62 * max(1, mb_strlen($k->kode)))), 1) }}pt; font-weight: bold; line-height: 1; color: #0B5D4B; white-space: nowrap">{{ $k->kode }}</div>
<img class="p" src="{{ $qr($k->kode) }}" alt="QR" style="left: 71mm; top: 18mm; width: 25mm; height: 25mm">
<div class="p kecil" style="left: 71mm; top: 45mm; width: 25mm; text-align: center">Pindai saat serah terima</div>
