<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Kartu {{ istilah('santri') }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #161A19; font-size: 6.5pt; }
    .kartu { position: relative; width: 85.6mm; height: 53.6mm; overflow: hidden; page-break-after: always; }
    .kartu:last-child { page-break-after: auto; }
    .pita { position: absolute; left: 0; top: 0; width: 85.6mm; height: 11mm; background: #0B5D4B; color: #FFFFFF; }
    .pita .logo { position: absolute; left: 2.5mm; top: 1.5mm; width: 8mm; height: 8mm; }
    .pita .judul { position: absolute; left: 12mm; top: 1.6mm; right: 2.5mm; }
    .pita .nama-pondok { font-size: 8pt; font-weight: bold; line-height: 1.1; }
    .pita .sub { font-size: 5.5pt; letter-spacing: .3pt; opacity: .9; }
    .foto { position: absolute; left: 3mm; top: 14mm; width: 19mm; height: 25mm; border: .3mm solid #0B5D4B; background: #E3F1EC; text-align: center; }
    .foto img { width: 19mm; height: 25mm; }
    .foto .kosong { padding-top: 10mm; font-size: 5.5pt; color: #5A6863; }
    .data { position: absolute; left: 25mm; top: 14mm; width: 36mm; }
    .data .nama { font-size: 8.5pt; font-weight: bold; line-height: 1.15; margin-bottom: 1.5mm; }
    .data table { border-collapse: collapse; }
    .data td { padding: .25mm 0; vertical-align: top; font-size: 6.2pt; }
    .data td.l { color: #5A6863; width: 11mm; }
    .qr { position: absolute; right: 3mm; top: 14mm; width: 19mm; height: 19mm; }
    .qr-ket { position: absolute; right: 3mm; top: 33.5mm; width: 19mm; text-align: center; font-size: 4.8pt; color: #5A6863; }
    .kaki { position: absolute; left: 0; top: 48.6mm; width: 85.6mm; height: 5mm; background: #E3F1EC; color: #0B5D4B; font-size: 5.5pt; text-align: center; padding-top: 1.2mm; }
    .belakang .isi { position: absolute; left: 4mm; right: 4mm; top: 4mm; }
    .belakang h3 { margin: 0 0 1.5mm; font-size: 7.5pt; color: #0B5D4B; text-align: center; }
    .belakang .janji { font-size: 6pt; line-height: 1.35; text-align: center; white-space: pre-line; }
    .sponsor { position: absolute; left: 4mm; right: 4mm; top: 30mm; text-align: center; }
    .sponsor img { height: 7mm; max-width: 17mm; margin: 0 1.5mm; }
    .alamat { position: absolute; left: 4mm; right: 4mm; top: 39.5mm; text-align: center; font-size: 5.2pt; color: #5A6863; }
</style>
</head>
<body>
@foreach ($santri as $s)
    {{-- Depan (semua posisi pakai top: dompdf meluberkan elemen ber-bottom ke halaman baru) --}}
    <div class="kartu">
        <div class="pita">
            @if ($pondok['logo'])
                <img class="logo" src="{{ $pondok['logo'] }}" alt="">
            @endif
            <div class="judul" @if (! $pondok['logo']) style="left: 3mm" @endif>
                <div class="nama-pondok">{{ $pondok['nama'] }}</div>
                <div class="sub">KARTU {{ mb_strtoupper(istilah('santri')) }}</div>
            </div>
        </div>
        <div class="foto">
            @if ($foto[$s->id])
                <img src="{{ $foto[$s->id] }}" alt="">
            @else
                <div class="kosong">FOTO<br>3 × 4</div>
            @endif
        </div>
        <div class="data">
            <div class="nama">{{ $s->nama }}</div>
            <table>
                <tr><td class="l">NIS</td><td>{{ $s->nis }}</td></tr>
                @if ($s->nisn)
                    <tr><td class="l">NISN</td><td>{{ $s->nisn }}</td></tr>
                @endif
                <tr><td class="l">Unit</td><td>{{ $s->unit->nama }}</td></tr>
                <tr><td class="l">Kelas</td><td>{{ $s->kelas?->nama ?? '—' }}</td></tr>
                @if ($s->tempat_lahir || $s->tanggal_lahir)
                    <tr><td class="l">TTL</td><td>{{ trim(($s->tempat_lahir ?? '').', '.($s->tanggal_lahir?->translatedFormat('j M Y') ?? ''), ', ') }}</td></tr>
                @endif
            </table>
        </div>
        <img class="qr" src="{{ $qr[$s->id] }}" alt="QR">
        <div class="qr-ket">{{ $s->nis }}</div>
        <div class="kaki">Berlaku selama menjadi {{ mb_strtolower(istilah('santri')) }} aktif</div>
    </div>

    {{-- Belakang --}}
    <div class="kartu belakang">
        <div class="isi">
            <h3>{{ $pondok['janji'] !== '' ? 'Janji '.istilah('santri') : 'Ketentuan Kartu' }}</h3>
            <div class="janji">{{ $pondok['janji'] !== '' ? $pondok['janji'] : "Kartu ini adalah identitas resmi ".mb_strtolower(istilah('santri'))." dan wajib dibawa selama berada di lingkungan pondok.\nBila menemukan kartu ini, mohon dikembalikan ke alamat di bawah." }}</div>
        </div>
        @if ($pondok['sponsor'] !== [])
            <div class="sponsor">
                @foreach ($pondok['sponsor'] as $logo)
                    <img src="{{ $logo }}" alt="">
                @endforeach
            </div>
        @endif
        <div class="alamat">
            {{ $pondok['alamat'] }}@if ($pondok['telepon']) · Telp. {{ $pondok['telepon'] }}@endif
        </div>
        <div class="kaki">{{ $pondok['nama'] }}</div>
    </div>
@endforeach
</body>
</html>
