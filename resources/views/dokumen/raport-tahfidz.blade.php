{{-- Raport tahfidz santri (docs/STANDAR-PDF.md): ringkasan, peta 30 juz, ujian tasmi', dan setoran terakhir. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Format\AngkaId;
    use App\Support\Tahfidz\HitungTahfidz;
    use App\Support\Tahfidz\Mushaf;
    use Illuminate\Support\HtmlString;
    $p = $progres;
    $hasil = fn (bool $lulus, ?string $teks): HtmlString => new HtmlString('<span class="'.($lulus ? 'tuntas' : 'merah').'">'.($lulus ? '✓ ' : '✗ ').e($teks).'</span>');
    $ringkas = [
        [$p['juz_penuh'], 'juz penuh'],
        [AngkaId::nilai($p['ayat_hafal'], 0), 'dari '.AngkaId::nilai(Mushaf::JUMLAH_AYAT, 0).' ayat'],
        [AngkaId::persen($p['persen_total']), 'dari 30 juz'],
        [AngkaId::persen($p['persen_target']), 'dari target'],
    ];
@endphp
@section('judul-berkas', 'Raport Tahfidz '.$santri->nama)
@section('gaya')
<style>
    table.juz { width: 100%; border-collapse: separate; border-spacing: 1mm; }
    table.juz td { width: 10%; border: .6pt solid #CBD5D1; text-align: center; padding: .9mm .5mm; font-size: 7.4pt; line-height: 1.15; }
    table.juz td.penuh { background: #22C55E; color: #0E1A16; border-color: #22C55E; font-weight: bold; } /* D-114/D-115: juz penuh = zamrud cerah bertinta gelap + ✓ */
    table.juz td.sebagian { background: #E3F1EC; color: #161A19; }
    table.juz td.target { border: 1.5pt solid #0B5D4B; }
    .nomor-juz { font-size: 9pt; font-weight: bold; display: block; }
    table.ringkas { width: 100%; border-collapse: collapse; }
    table.ringkas td { width: 25%; text-align: center; padding: 1.4mm; border: .6pt solid #CBD5D1; background: #F8FAF9; line-height: 1.2; }
    .besar { font-size: 14pt; font-weight: bold; color: #0B5D4B; display: block; }
    .bar { page-break-after: avoid; margin: 1.6mm 0 1mm; }
    table.nilai td { padding: 1.6px 5px; }
</style>
@endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">RAPORT TAHFIDZ AL-QUR'AN</div>
    <div class="judul-arab" style="font-size: 13pt; margin-bottom: 1.5mm">{{ ArabPdf::tampil('تقرير تحفيظ القرآن الكريم') }}</div>
    <x-pdf.identitas :kiri="[['Nama', $santri->nama], ['Kelas', $santri->kelas?->nama], ['Target', $p['target'] ?? 'Belum ditetapkan']]" :kanan="[['NIS', $santri->nis], ['Level BTQ', $p['btq']?->level?->nama]]" />

    <div class="bar">Ringkasan capaian</div>
    <table class="ringkas"><tr>@foreach ($ringkas as [$n, $ket])<td><span class="besar">{{ $n }}</span>{{ $ket }}</td>@endforeach</tr></table>

    <div class="utuh">
        <div class="bar">Peta 30 juz</div>
        <table class="juz">
            @foreach (array_chunk($juz, 10) as $baris)
                <tr>
                    @foreach ($baris as $j)
                        @php
                            $persen = HitungTahfidz::persenJuz($j['juz'], $p['per_juz'][$j['juz'] - 1] ?? 0);
                            $kelas = $persen >= 100 ? 'penuh' : ($persen > 0 ? 'sebagian' : '');
                        @endphp
                        <td class="{{ $kelas }} {{ in_array($j['juz'], $p['juz_target'], true) ? 'target' : '' }}"><span class="nomor-juz">{{ $j['juz'] }}</span>@if ($persen >= 100)✓ @endif{{ $persen }}%</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        <div class="kecil">Kotak hijau bertanda ✓ = juz hafal penuh; bergaris zamrud tebal = juz target tahun ini.</div>
    </div>

    <div class="bar">Ujian tasmi'</div>
    <x-pdf.tabel kosong="Belum ada ujian tasmi'." :kolom="[['Juz', 14, 'n'], ['Tanggal', 30, 'n'], ['Kelancaran', 26, 'n'], ['Tajwid', 24, 'n'], ['Fashahah', 24, 'n'], ['Nilai', 22, 'n'], ['Predikat', null]]" :baris="$p['tasmi']->map(fn ($t): array => [
        $t->juz, $t->tanggal->translatedFormat('j M Y'), $t->nilai_kelancaran, $t->nilai_tajwid, $t->nilai_fashahah, AngkaId::nilai((float) $t->nilai_akhir, 1), $hasil((bool) $t->lulus, $t->predikat),
    ])->all()" />

    <div class="bar">Setoran terakhir</div>
    <x-pdf.tabel kosong="Belum ada setoran." :kolom="[['Tanggal', 26, 'n'], ['Jenis', 46], ['Rentang', null], ['Ayat', 13, 'n'], ['Nilai', 15, 'n'], ['Predikat', 34]]" :baris="$p['setoran']->map(fn ($s): array => [
        $s->tanggal->translatedFormat('j M Y'), $s->jenis->getLabel(), $s->rentang(), $s->jumlah_ayat, AngkaId::nilai(($s->nilai_kelancaran + $s->nilai_tajwid) / 2, 1), $hasil((bool) $s->lulus, $s->predikat),
    ])->all()">
        <x-pdf.ttd :kolom="[['jabatan' => istilah('wali').','], ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$tanggal, 'jabatan' => 'Koordinator Tahfidz,']]" />
    </x-pdf.tabel>
@endsection
