{{--
    Rapor diniyah berbahasa Arab (kanan→kiri). dompdf tidak mendukung bidi, maka urutan kolom ditulis
    terbalik (kolom pertama secara logis ada di paling kanan) dan teks Arab dibentuk lewat ArabPdf (D-057).
--}}
@php
    use App\Support\Dokumen\ArabPdf;
    $ar = fn (?string $t, int $maks = 0) => ArabPdf::tampil($t, $maks);
    $angka = fn (mixed $n): string => $pengaturan->angka_arab ? ArabPdf::angkaArab((string) $n) : (string) $n;
    $adaArab = fn (?string $t): bool => $t !== null && preg_match('/\p{Arabic}/u', $t) === 1;
    $semesterAr = [1 => 'الفصل الدراسي الأول', 2 => 'الفصل الدراسي الثاني'];
@endphp
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor Diniyah</title>
    @include('dokumen._gaya-akademik')
    <style>
        table.grid td, table.grid th { text-align: right; }
        table.grid th .ar, table.data .ar { font-size: 12pt; }
        table.data td.l { width: 34mm; text-align: right; }
        table.data td.v { text-align: right; }
    </style>
</head>
<body>
@foreach ($rapor as $r)
    @php($d = $r['data'])
    <div class="halaman">
        @if ($r['draf'])
            <div class="draf">DRAF</div>
        @endif
        @include('dokumen._kop-akademik', ['unitNama' => $d['unit']['nama'] ?? null])

        <div class="tengah">{!! $ar($pengaturan->judul_arab ?: 'كشف الدرجات') !!}</div>
        <div class="sub">
            {{ $pengaturan->judul ?: 'Laporan Hasil Belajar Diniyah' }} · {{ $d['tahun_ajaran'] }}<br>
            <span class="ar-kecil">{!! $ar($semesterAr[(int) $d['semester']] ?? '') !!}</span>
        </div>

        <table class="data">
            <tr>
                <td class="v">{{ $d['kelas']['nama'] }}</td><td class="l">{!! $ar('الفصل') !!}</td>
                <td class="v"><strong>{{ $d['santri']['nama'] }}</strong></td><td class="l">{!! $ar('اسم الطالب') !!}</td>
            </tr>
            <tr>
                <td class="v">{{ $r['nomor'] ?? '—' }}</td><td class="l">{!! $ar('رقم الكشف') !!}</td>
                <td class="v">{{ $d['santri']['nis'] }}</td><td class="l">{!! $ar('رقم القيد') !!}</td>
            </tr>
        </table>

        <table class="grid" style="margin-top:3mm">
            <thead>
            <tr>
                <th>{!! $ar('ملاحظة') !!}</th>
                <th style="width:22mm">{!! $ar('التقدير') !!}</th>
                <th style="width:16mm">{!! $ar('الدرجة') !!}</th>
                <th style="width:18mm">{!! $ar('الحد الأدنى') !!}</th>
                <th style="width:60mm">{!! $ar('المادة') !!}</th>
                <th style="width:9mm">{!! $ar('الرقم') !!}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($d['mapel'] as $i => $m)
                <tr>
                    <td class="kecil">
                        @if ($m['tuntas'] === true)<span class="tuntas">✓</span>
                        @elseif ($m['tuntas'] === false)<span class="belum">✗</span>
                        @endif
                        @if ($adaArab($m['deskripsi']))
                            <span class="ar-kecil">{!! $ar($m['deskripsi'], 40) !!}</span>
                        @else
                            {{ $m['deskripsi'] }}
                        @endif
                    </td>
                    <td class="tengah"><span class="ar-kecil">{!! $ar($m['predikat_arab'] ?? $m['predikat_label'] ?? '—') !!}</span></td>
                    <td class="angka"><strong>{{ $m['nilai'] === null ? '—' : $angka(number_format((float) $m['nilai'], 0)) }}</strong></td>
                    <td class="angka">{{ $angka($m['kkm']) }}</td>
                    <td>
                        @if ($m['nama_arab'])
                            {!! $ar($m['nama_arab']) !!}
                        @else
                            {{ $m['nama'] }}
                        @endif
                    </td>
                    <td class="tengah">{{ $angka($i + 1) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="2" class="angka">
                    {{ $d['rata'] === null ? '—' : $angka(number_format((float) $d['rata'], 2)) }}
                    @if ($pengaturan->tampilkan_peringkat && $d['peringkat'])
                        · {{ $angka($d['peringkat']) }}/{{ $angka($d['jumlah_santri']) }}
                    @endif
                </td>
                <td class="angka"><strong>{{ $angka(number_format((float) $d['jumlah'], 0)) }}</strong></td>
                <td colspan="3">{!! $ar('المجموع / المعدل') !!}</td>
            </tr>
            </tbody>
        </table>
        @include('dokumen._rapor-umum')

        <table style="width:100%; margin-top:3mm"><tr>
            <td style="width:50%; vertical-align:top; padding-right:3mm">
                <table class="grid">
                    <tr><th colspan="2">{!! $ar('الغياب') !!}</th></tr>
                    <tr><td class="angka" style="width:22mm">{{ $angka($d['kehadiran']['sakit']) }}</td><td>{!! $ar('مريض') !!}</td></tr>
                    <tr><td class="angka">{{ $angka($d['kehadiran']['izin']) }}</td><td>{!! $ar('بإذن') !!}</td></tr>
                    <tr><td class="angka">{{ $angka($d['kehadiran']['alpa']) }}</td><td>{!! $ar('بدون إذن') !!}</td></tr>
                </table>
            </td>
            <td style="width:50%; vertical-align:top">
                <table class="grid">
                    <tr><th colspan="2">{!! $ar('السلوك') !!}</th></tr>
                    <tr>
                        <td>{{ $r['sikap'] && ! $adaArab($r['sikap']) ? $r['sikap'] : '' }}@if ($adaArab($r['sikap'])){!! $ar($r['sikap'], 40) !!}@endif</td>
                        <td style="width:28mm">{!! $ar($r['predikat_sikap']?->labelArab() ?? '—') !!}</td>
                    </tr>
                </table>
            </td>
        </tr></table>

        <table class="grid" style="margin-top:3mm">
            <tr><th>{!! $ar('ملاحظات ولي الفصل') !!}</th></tr>
            <tr><td style="height:12mm">
                @if ($adaArab($r['catatan']))
                    {!! $ar($r['catatan'], 80) !!}
                @else
                    {{ $r['catatan'] ?: '—' }}
                @endif
            </td></tr>
        </table>

        <table class="ttd">
            <tr>
                <td>{!! $ar('ولي الأمر') !!}<div class="ruang"></div>(................................)</td>
                <td>{{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ $tanggal }}<br>{!! $ar('ولي الفصل') !!}<div class="ruang"></div><strong>{{ $d['wali_kelas'] ?? '................................' }}</strong></td>
            </tr>
            <tr>
                <td colspan="2">{!! $ar('مدير المعهد') !!}<br><span class="kecil">{{ $pengaturan->jabatan_kepala ?: 'Mudir' }}</span><div class="ruang"></div><strong>{{ $d['unit']['kepala'] ?? '................................' }}</strong></td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
