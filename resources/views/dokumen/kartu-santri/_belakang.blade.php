{{-- Sisi belakang: latar terang untuk pemindaian. QR = UUID (presensi & kasir), barcode = NIS (kasir). --}}
<div style="left: -{{ $luber }}mm; top: -{{ $luber }}mm; width: {{ 54 + 2 * $luber }}mm; height: {{ 82 + $luber }}mm; background: #FBF8EF"></div>
<div class="b-judul">{{ $janji ? 'JANJI '.mb_strtoupper(istilah('santri')) : 'KETENTUAN KARTU' }}</div>
<div class="b-aksen"></div>
<table class="b-isi">
    @if ($janji)
        <tr><td class="janji">{{ $janji }}</td></tr>
    @else
        @foreach ([
            'Identitas resmi '.mb_strtolower(istilah('santri')).' selama di pondok.',
            'Untuk presensi, koperasi, dan izin.',
            'Tidak boleh dipinjamkan kepada siapa pun.',
            'Bila hilang, segera lapor ke administrasi.',
        ] as $i => $t)
            <tr><td class="no">{{ $i + 1 }}</td><td>{{ $t }}</td></tr>
        @endforeach
    @endif
</table>
<div class="b-qr-alas"></div>
<img class="b-qr" src="{{ $k['qr'] }}" alt="QR">
<div class="b-sah">Mengesahkan,<br>{{ \Illuminate\Support\Str::limit($k['jabatan'], 48) }}</div>
<div class="b-sah-nama">{{ \Illuminate\Support\Str::limit($k['pengesah'] ?: '……………………', 48) }}</div>
@if ($k['barcode'])
    <div class="b-kode-alas"></div>
    <img class="b-kode" src="{{ $k['barcode'] }}" alt="Barcode">
    <div class="b-kode-teks">{{ $k['nis'] }}</div>
@endif
@if ($sponsor !== [])
    <table class="b-sponsor"><tr>@foreach ($sponsor as $logo)<td><img src="{{ $logo }}" alt=""></td>@endforeach</tr></table>
@endif
<div class="b-alamat" style="top: {{ $sponsor !== [] ? 73.4 : 70 }}mm"><strong>Bila ditemukan, mohon dikembalikan ke:</strong><br>{{ \Illuminate\Support\Str::limit($k['alamat'], 110) }}@if ($k['kontak'])<br>{{ $k['kontak'] }}@endif</div>
<div style="left: -{{ $luber }}mm; top: 81.6mm; width: {{ 54 + 2 * $luber }}mm; height: .5mm; background: #C9A227"></div>
<div style="left: -{{ $luber }}mm; top: 82.1mm; width: {{ 54 + 2 * $luber }}mm; height: {{ 3.48 + $luber }}mm; background: #0B5D4B"></div>
