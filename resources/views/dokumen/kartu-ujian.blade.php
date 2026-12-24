{{-- Kartu peserta CBT mesin lama (tanpa ruang, meja, dan QR): 8 per A4 (D-232). --}}
@php
    use App\Support\Dokumen\FotoSantriPdf;
    $isi = $peserta->values()->map(fn ($p): array => [
        'judul' => 'KARTU PESERTA CBT', 'acara' => $ujian->judul.' · '.$ujian->mapel?->nama,
        'nomor' => (string) $p->kode_akses, 'nama' => (string) $p->santri?->nama, 'nis' => $p->santri?->nis, 'rombel' => (string) $p->kelas?->nama,
        'foto' => $p->santri ? FotoSantriPdf::dataUri($p->santri) : null, 'qr' => null,
        'kotak' => [['Jadwal', $ujian->mulai?->translatedFormat('d M Y H.i') ?? '–'], ['Durasi', $ujian->durasi_menit.' menit']],
        'catatan' => "Nomor besar di atas adalah kode akses. Masuk di {$url} dengan NIS, kode akses, dan token dari pengawas. Jangan bagikan kartu ini.",
    ])->all();
@endphp
@include('dokumen.ujian._lembar', ['judul' => 'Kartu Peserta CBT', 'isi' => $isi, 'kolom' => 2, 'baris' => 4, 'lebar' => 99, 'tinggi' => 70, 'sel' => 'dokumen.ujian._sel-peserta'])
