{{-- Legger nilai kelas, A4 lanskap (docs/STANDAR-PDF.md). KKM ditulis di kepala kolom supaya ikut berulang di setiap halaman. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Format\AngkaId;
    use Illuminate\Support\HtmlString;
    $mapel = $rekap['mapel'];
    $lebar = min(14, 128 / max(1, count($mapel)));
    $kolom = [['No', 7, 'n'], ['NIS', 17], [istilah('santri'), null],
        ...array_map(fn (array $m): array => [new HtmlString(e($m['kode']).'<br><span class="kkm">'.e($m['kkm']).'</span>'), $lebar, 'n'], $mapel),
        ['Jumlah', 13, 'n'], ['Rata', 12, 'n'], ['Rank', 9, 'n'], [new HtmlString('Belum<br>tuntas'), 12, 'n'], ['S', 6, 'n'], ['I', 6, 'n'], ['A', 6, 'n']];
    $merah = fn (string $t): HtmlString => new HtmlString('<span class="merah">'.e($t).'</span>');
    $baris = array_map(function (array $s, int $i) use ($mapel, $merah): array {
        $nilai = array_map(function (array $m) use ($s, $merah): string|HtmlString {
            $n = $s['nilai'][$m['mapel_kelas_id']] ?? null;
            $angka = AngkaId::nilai(isset($n['nilai']) ? (float) $n['nilai'] : null, 0);

            return ($n['tuntas'] ?? null) === false ? $merah($angka.'✗') : $angka;
        }, $mapel);
        $belum = count(array_filter($s['nilai'], fn (array $n): bool => $n['tuntas'] === false));

        return [$i + 1, $s['nis'], $s['nama'], ...$nilai, AngkaId::nilai((float) $s['jumlah'], 0), AngkaId::nilai($s['rata'] === null ? null : (float) $s['rata']), $s['peringkat'] ?? '–',
            $belum > 0 ? $merah((string) $belum) : '0', $s['kehadiran']['sakit'], $s['kehadiran']['izin'], $s['kehadiran']['alpa']];
    }, array_values($rekap['santri']), array_keys(array_values($rekap['santri'])));
@endphp
@section('judul-berkas', 'Legger '.$kelas->nama)
@section('gaya')
<style>
    table.nilai { font-size: 7.2pt; }
    table.nilai th, table.nilai td { padding: 2.4px 1.5px; }
    table.nilai th { font-size: {{ $lebar < 9 ? 5.4 : 6.6 }}pt; line-height: 1.15; }
    .kkm { font-weight: normal; font-size: 6pt; }
</style>
@endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">LEGGER NILAI</div>
    <div class="subjudul">Kelas {{ $kelas->nama }} · Tahun Ajaran {{ $rekap['tahun_ajaran']->nama }} · Semester {{ $rekap['semester']->getLabel() }}@unless ($rekap['semua_final']) · <span class="merah">DRAF: sebagian nilai belum final</span>@endunless</div>
    <x-pdf.tabel :kolom="$kolom" :baris="$baris" :penuh="271">
        <p class="kecil">Keterangan mapel: @foreach ($mapel as $m)<strong>{{ $m['kode'] }}</strong> = {{ $m['nama'] }}{{ $loop->last ? '. ' : '; ' }}@endforeach Angka di bawah kode mapel = KKM. ✗ = belum tuntas KKM. Dicetak {{ now()->translatedFormat('j F Y H.i') }}.</p>
    </x-pdf.tabel>
@endsection
