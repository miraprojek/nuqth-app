@include('dokumen.ujian._awal')
@forelse ($ruang as $r)
@php $ba = $r['rs']->berita_acara ?? []; $rk = $ba['rekap'] ?? []; @endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $r['rs']->ruang->nama])
    <p>Pada hari {{ $r['rs']->tanggal->translatedFormat('l, d F Y') }}, sesi {{ $r['rs']->sesi_ke }}, telah dilaksanakan ujian tulis {{ $r['jadwal'] }}
        mulai pukul {{ $ba['mulai_aktual'] ?? $r['rs']->mulai->format('H.i') }} sampai {{ $ba['selesai_aktual'] ?? $r['rs']->selesai->format('H.i') }} di {{ $r['rs']->ruang->nama }}.</p>
    <table class="data">
        @foreach (['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'] as $k => $l)
            <tr><td class="l">{{ $l }}</td><td class="angka" style="text-align:left">{{ $rk[$k] ?? 0 }} peserta</td></tr>
        @endforeach
        <tr><td class="l">Jumlah peserta</td><td>{{ count($r['peserta']) }}</td></tr>
    </table>
    @php $absen = array_filter($r['peserta'], fn ($p) => in_array($p['kehadiran'], ['izin', 'sakit', 'alpa'], true)); @endphp
    @if ($absen)<h2>Peserta tidak hadir</h2><p>{{ collect($absen)->map(fn ($p) => $p['no'].' '.$p['nama'].' ('.$p['kehadiran'].')')->implode('; ') }}</p>@endif
    <h2>Catatan pelaksanaan</h2>
    <p>{{ $ba['catatan'] ?? '—' }}</p>
    <table class="ttd"><tr><td></td><td>Pengawas,<br>@if ($r['ttd'])<img src="{{ $r['ttd'] }}" style="height:18mm" alt="">@else<div class="ruang"></div>@endif<br>{{ $r['pengawas'] }}</td></tr></table>
    <p class="kecil">Difinalkan {{ $r['rs']->ba_final_pada?->translatedFormat('d F Y H.i') }}</p>
</div>
@empty
<div class="halaman">@include('dokumen.ujian._kepala')<p>Belum ada berita acara yang difinalkan.</p></div>
@endforelse
@include('dokumen.ujian._akhir')
