@include('dokumen.ujian._awal')
<table style="width:100%; border-collapse:separate; border-spacing:3mm">
@foreach ($amplop->chunk(2) as $baris)
    <tr>
    @foreach ($baris as $a)
        <td class="kotak" style="width:50%; vertical-align:top">
            <table style="width:100%"><tr>
                <td style="vertical-align:top">
                    <div class="kecil">{{ $event->nama }}</div>
                    <div style="font-size:11pt; font-weight:bold">{{ $a->jadwal->mapel->nama }} · tk {{ $a->jadwal->tingkat }}</div>
                    <div>{{ $a->ruangSesi->ruang->nama }} · {{ $a->jadwal->tanggal->translatedFormat('D, d M') }} · {{ $a->jadwal->mulai->format('H.i') }}</div>
                    <div>Naskah {{ $a->jumlah_naskah }} · LJK {{ $a->jumlah_ljk }}</div>
                    <div class="kode" style="font-size:12pt; font-weight:bold">{{ $a->kode }}</div>
                </td>
                <td style="width:24mm"><img src="{{ $qr($a->kode) }}" style="width:22mm; height:22mm" alt=""></td>
            </tr></table>
        </td>
    @endforeach
    </tr>
@endforeach
</table>
@include('dokumen.ujian._akhir')
