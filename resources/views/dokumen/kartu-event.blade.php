{{-- Kartu peserta event ber-QR: 8 per A4 (D-232). --}}
@php
    use App\Support\Dokumen\FotoSantriPdf;
    $isi = $kartu->map(fn (array $k): array => [
        'judul' => 'KARTU PESERTA UJIAN', 'acara' => $event->nama.' · '.$event->tahunAjaran->nama.' · Semester '.$event->semester->getLabel(),
        'nomor' => (string) $k['p']->no_peserta, 'nama' => $k['p']->santri->nama, 'nis' => $k['p']->santri->nis, 'rombel' => $k['p']->kelas->nama,
        'foto' => FotoSantriPdf::dataUri($k['p']->santri), 'qr' => $k['qr'],
        'kotak' => [['Ruang', $k['p']->ruang->nama ?? 'Lihat pengumuman'], ['No. meja', (string) ($k['p']->kursi ?? '–')], ...($pakaiCbt ? [['Kode CBT', $k['p']->kode_akses]] : [])],
        'catatan' => 'Wajib dibawa setiap sesi. QR untuk pemeriksaan identitas.'.($pakaiCbt ? ' Kode CBT bersifat pribadi.' : ''),
    ])->all();
@endphp
@include('dokumen.ujian._lembar', ['judul' => 'Kartu Peserta Ujian', 'isi' => $isi, 'kolom' => 2, 'baris' => 4, 'lebar' => 99, 'tinggi' => 70, 'sel' => 'dokumen.ujian._sel-peserta'])
