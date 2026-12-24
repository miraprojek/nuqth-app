{{-- Rekap kehadiran: per santri potret, per kelas lanskap (docs/STANDAR-PDF.md). --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Format\AngkaId;
    use Illuminate\Support\HtmlString;
    $lebar = ['nis' => 18, 'unit' => 62, 'kelas' => 30, 'persen' => $lanskap ? 22 : 16];
    $kepala = [['No', 9, 'n'], ...array_map(fn (array $k): array => [$k[1], $lebar[$k[0]] ?? ($k[0] === 'nama' ? null : ($lanskap ? null : 14.5)), in_array($k[0], ['nis', 'nama', 'unit', 'kelas'], true) ? '' : 'n'], $kolom)];
    $sel = function (array $b, string $kunci): mixed {
        if ($kunci !== 'persen') {
            return $b[$kunci] ?? '';
        }
        $persen = AngkaId::persen($b['persen']);

        return $b['persen'] !== null && $b['persen'] < 85 ? new HtmlString('<span class="merah">'.$persen.'</span>') : $persen;
    };
    $baris = array_map(fn (array $b, int $i): array => [$i + 1, ...array_map(fn (array $k): mixed => $sel($b, $k[0]), $kolom)], $data['baris'], array_keys($data['baris']));
@endphp
@section('judul-berkas', $data['judul'])
@section('gaya') <style>table.nilai { font-size: {{ $lanskap ? 8.5 : 7.6 }}pt; } table.nilai th { font-size: {{ $lanskap ? 7.6 : 6 }}pt; padding: 3px 1px; line-height: 1.15; }</style> @endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">{{ mb_strtoupper($data['judul']) }}</div>
    <div class="subjudul">{{ $data['periode'] }}</div>
    <x-pdf.tabel :kolom="$kepala" :baris="$baris" :penuh="$lanskap ? 271 : 184" kosong="Tidak ada data.">
        <p class="kecil">Hari efektif mengikuti hari sekolah dan kalender akademik. Hari tanpa catatan dihitung "belum tercatat", bukan alpa.
            % Hadir = (hadir + dispensasi) ÷ hari tercatat; di bawah 85% dicetak merah. Dicetak {{ now()->translatedFormat('j F Y H.i') }}.</p>
    </x-pdf.tabel>
@endsection
