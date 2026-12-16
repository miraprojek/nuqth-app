<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bukti Pendaftaran {{ $p->nomor }}</title>
@include('dokumen._gaya')
<style>
    @page { margin: 14mm; }
    body { color: #161A19; font-size: 10pt; }
    .kartu { border: 1.5px solid #0B5D4B; border-radius: 4mm; padding: 7mm; }
    .label { color: #5A6863; font-size: 8pt; text-transform: uppercase; letter-spacing: 1pt; }
    .nomor { font-family: "DejaVu Sans Mono", monospace; font-size: 22pt; font-weight: bold; color: #0B5D4B; letter-spacing: 1pt; margin: 2mm 0 4mm; }
    table.rinci { width: 100%; border-collapse: collapse; }
    table.rinci td { padding: 1.8mm 0; border-bottom: 1px solid #DDE5E1; vertical-align: top; }
    table.rinci td.k { color: #5A6863; width: 38%; }
    .qr { text-align: center; }
    .qr img { width: 32mm; height: 32mm; }
    .kecil { font-size: 8pt; color: #5A6863; }
</style>
</head>
<body>
@include('dokumen._kop')
<div class="kartu">
    <table style="width: 100%"><tr>
        <td>
            <div class="label">Bukti pendaftaran SPMB</div>
            <div class="nomor">{{ $p->nomor }}</div>
        </td>
        <td class="qr" style="width: 36mm"><img src="{{ $qr }}" alt=""><div class="kecil">Cek status</div></td>
    </tr></table>
    <table class="rinci">
        <tr><td class="k">Nama calon {{ mb_strtolower(istilah('santri')) }}</td><td><strong>{{ $p->nama }}</strong></td></tr>
        <tr><td class="k">Tempat, tanggal lahir</td><td>{{ $p->tempat_lahir ? $p->tempat_lahir.', ' : '' }}{{ $p->tanggal_lahir->translatedFormat('j F Y') }}</td></tr>
        <tr><td class="k">Jenjang / gelombang</td><td>{{ $p->gelombang->unit->nama }} — {{ $p->gelombang->nama }}</td></tr>
        <tr><td class="k">Jalur</td><td>{{ $p->jalur->nama }}</td></tr>
        <tr><td class="k">Tipe asrama</td><td>{{ \App\Models\SpmbPendaftar::TIPE_ASRAMA[$p->tipe_asrama] ?? $p->tipe_asrama }}</td></tr>
        <tr><td class="k">{{ istilah('wali') }}</td><td>{{ $p->wali_nama }} ({{ \App\Support\Masker::phone($p->wali_phone) }})</td></tr>
        <tr><td class="k">Tanggal daftar</td><td>{{ $p->created_at?->translatedFormat('j F Y H:i') }}</td></tr>
        @if ($p->gelombang->pengumuman_pada)
            <tr><td class="k">Pengumuman hasil</td><td>{{ $p->gelombang->pengumuman_pada->translatedFormat('l, j F Y') }}</td></tr>
        @endif
    </table>
    <p class="kecil">Cek status di {{ $url }} dengan nomor pendaftaran dan tanggal lahir. Simpan bukti ini sampai daftar ulang.</p>
</div>
</body>
</html>
