<?php

namespace App\Api;

use App\Models\AbsensiHarian;
use App\Models\Berita;
use App\Models\BuktiTransfer;
use App\Models\IzinSantri;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\Kamar;
use App\Models\Kelas;
use App\Models\LaporanKerusakan;
use App\Models\Mapel;
use App\Models\NotifikasiOutbox;
use App\Models\Pegawai;
use App\Models\Pelanggaran;
use App\Models\Pembayaran;
use App\Models\Pengumuman;
use App\Models\Pesan;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\SpmbGelombang;
use App\Models\SpmbPendaftar;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\Tagihan;
use App\Models\Tiket;
use App\Models\TiketBalasan;
use App\Models\UksKunjungan;
use App\Models\Wali;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Masker;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Bentuk data REST API v1, satu fungsi per skema di `App\Api\Skema` (tes kontrak memastikan cocok).
 *
 * Aturan privasi (SPEC §14, CLAUDE.md): tidak pernah NIK lengkap (hanya 4 digit akhir), sandi, token,
 * rekening, atau catatan konseling. Kontak wali dimasking kecuali token berskop `wali:read_contact`.
 */
final class Format
{
    /** @return array{id: int, nama: string}|null */
    public static function rujukan(?Model $m, string $kolom = 'nama'): ?array
    {
        if ($m === null) {
            return null;
        }

        return ['id' => (int) $m->getKey(), 'nama' => (string) $m->getAttribute($kolom)];
    }

    public static function nilai(mixed $v): ?string
    {
        return match (true) {
            $v === null => null,
            $v instanceof BackedEnum => (string) $v->value,
            default => (string) $v,
        };
    }

    public static function tanggal(?DateTimeInterface $d): ?string
    {
        return $d?->format('Y-m-d');
    }

    public static function waktu(?DateTimeInterface $d): ?string
    {
        return $d?->format(DATE_ATOM);
    }

    /** @return array<string, mixed> */
    public static function santri(Santri $s): array
    {
        return [
            'id' => $s->id, 'nis' => $s->nis, 'nisn' => $s->nisn, 'nama' => $s->nama, 'nama_panggilan' => $s->nama_panggilan,
            'jk' => self::nilai($s->jk), 'tempat_lahir' => $s->tempat_lahir, 'tanggal_lahir' => self::tanggal($s->tanggal_lahir),
            'status' => self::nilai($s->status), 'unit' => self::rujukan($s->unit), 'kelas' => self::rujukan($s->kelas),
            'tanggal_masuk' => self::tanggal($s->tanggal_masuk), 'kode_unik_bayar' => $s->kode_unik_bayar,
        ];
    }

    /** @return array<string, mixed> */
    public static function santriRinci(Santri $s, bool $kontak): array
    {
        $nik = $s->nik;

        return self::santri($s) + [
            'alamat' => $s->alamat, 'asal_sekolah' => $s->asal_sekolah,
            'nik_akhir' => is_string($nik) && strlen($nik) >= 4 ? substr($nik, -4) : null,
            'wali' => $s->wali->map(fn (Wali $w): array => self::wali($w, $kontak))->values()->all(),
            'rombel' => array_values(array_map(fn (Kelas $k): array => ['id' => $k->id, 'nama' => $k->nama, 'tipe' => $k->tipe_rombel->value, 'unit' => $k->unit->kode], AnggotaRombel::perTipe($s))),
        ];
    }

    /** @return array<string, mixed> */
    public static function wali(Wali $w, bool $kontak): array
    {
        return [
            'id' => $w->id, 'nama' => $w->nama, 'hubungan' => (string) self::nilai($w->hubungan),
            'phone' => $kontak ? $w->phone : Masker::phone($w->phone),
            'email' => $kontak ? $w->email : ($w->email === null ? null : preg_replace('/(?<=^.).*(?=@)/u', '***', $w->email)),
            'kontak_dimasking' => ! $kontak,
        ];
    }

    /** @return array<string, mixed> */
    public static function kelas(Kelas $k): array
    {
        return [
            'id' => $k->id, 'nama' => $k->nama, 'tingkat' => $k->tingkat, 'unit' => self::rujukan($k->unit), 'tahun_ajaran_id' => $k->tahun_ajaran_id,
            'wali_kelas' => $k->waliKelas === null ? null : ['id' => $k->waliKelas->id, 'nama' => (string) $k->waliKelas->user->name],
            'kapasitas' => $k->kapasitas, 'jumlah_santri' => (int) ($k->getAttribute('santri_aktif_count') ?? 0),
            'tipe_rombel' => $k->tipe_rombel->value, 'program' => $k->program?->value,
        ];
    }

    /** @return array<string, mixed> */
    public static function mapel(Mapel $m): array
    {
        return ['id' => $m->id, 'kode' => $m->kode, 'nama' => $m->nama, 'nama_arab' => $m->nama_arab, 'kelompok' => (string) self::nilai($m->kelompok), 'kkm' => $m->kkm, 'unit' => self::rujukan($m->unit), 'rumpun' => $m->rumpun->value, 'bobot_sks' => $m->bobot_sks];
    }

    /** @return array<string, mixed> */
    public static function jadwal(Jadwal $j): array
    {
        return [
            'id' => $j->id, 'hari' => (string) self::nilai($j->hari), 'kelas' => self::rujukan($j->kelas), 'mapel' => self::rujukan($j->mapelKelas->mapel),
            'jam_ke' => $j->jamPelajaran->urutan, 'mulai' => substr($j->jamPelajaran->mulai, 0, 5), 'selesai' => substr($j->jamPelajaran->selesai, 0, 5), 'ruang' => self::rujukan($j->ruang),
            'rumpun' => $j->mapelKelas->mapel->rumpun->value, 'tipe_rombel' => $j->kelas->tipe_rombel->value,
        ];
    }

    /** @return array<string, mixed> */
    public static function absensiHarian(AbsensiHarian $a): array
    {
        return [
            'id' => $a->id, 'tanggal' => self::tanggal($a->tanggal), 'santri' => self::rujukan($a->santri), 'kelas' => self::rujukan($a->kelas),
            'status' => (string) self::nilai($a->status), 'keterangan' => $a->keterangan, 'metode' => (string) self::nilai($a->metode),
        ];
    }

    /** @return array<string, mixed> */
    public static function jurnalMengajar(JurnalMengajar $j): array
    {
        return [
            'id' => $j->id, 'jadwal_id' => $j->jadwal_id, 'kelas_id' => $j->kelas_id, 'tanggal' => self::tanggal($j->tanggal),
            'materi' => $j->materi, 'catatan' => $j->catatan, 'terverifikasi' => $j->diverifikasi_pada !== null,
            'rombel' => $j->rombel_label, 'ketercapaian' => $j->ketercapaian?->value, 'ada_foto' => $j->foto !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function setoran(SetoranHafalan $s): array
    {
        return [
            'id' => $s->id, 'tanggal' => self::tanggal($s->tanggal), 'santri' => self::rujukan($s->santri), 'jenis' => (string) self::nilai($s->jenis),
            'surah_awal' => $s->surah_awal, 'ayat_awal' => $s->ayat_awal, 'surah_akhir' => $s->surah_akhir, 'ayat_akhir' => $s->ayat_akhir,
            'jumlah_ayat' => $s->jumlah_ayat, 'juz_awal' => $s->juz_awal, 'juz_akhir' => $s->juz_akhir,
            'nilai_kelancaran' => $s->nilai_kelancaran, 'nilai_tajwid' => $s->nilai_tajwid, 'predikat' => $s->predikat, 'lulus' => $s->lulus,
            'dibatalkan' => $s->alasan_batal !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function izinSantri(IzinSantri $i): array
    {
        return [
            'id' => $i->id, 'nomor' => $i->nomor, 'santri' => self::rujukan($i->santri), 'jenis' => (string) self::nilai($i->jenis),
            'keperluan' => $i->keperluan, 'tujuan' => $i->tujuan, 'mulai' => self::waktu($i->mulai), 'rencana_kembali' => self::waktu($i->rencana_kembali),
            'aktual_keluar' => self::waktu($i->aktual_keluar), 'aktual_kembali' => self::waktu($i->aktual_kembali), 'status' => (string) self::nilai($i->status),
        ];
    }

    /** @return array<string, mixed> */
    public static function kamar(Kamar $k): array
    {
        return [
            'id' => $k->id, 'nama' => $k->nama, 'lantai' => $k->lantai, 'gedung' => self::rujukan($k->gedung), 'kapasitas' => $k->kapasitas,
            'terisi' => (int) ($k->getAttribute('penghuni_aktif_count') ?? 0),
            'musyrif' => $k->musyrif === null ? null : ['id' => $k->musyrif->id, 'nama' => (string) $k->musyrif->user->name], 'is_aktif' => $k->is_aktif,
        ];
    }

    /** @return array<string, mixed> */
    public static function pelanggaran(Pelanggaran $p): array
    {
        return [
            'id' => $p->id, 'waktu' => self::waktu($p->waktu), 'santri' => self::rujukan($p->santri), 'kategori' => $p->kategori->nama,
            'poin' => $p->poin, 'uraian' => $p->uraian, 'status' => $p->status,
        ];
    }

    /** @return array<string, mixed> */
    public static function kunjunganUks(UksKunjungan $k): array
    {
        return [
            'id' => $k->id, 'waktu_datang' => self::waktu($k->waktu_datang), 'santri' => self::rujukan($k->santri), 'keluhan' => $k->keluhan,
            'prioritas' => $k->prioritas, 'kondisi_pulang' => self::nilai($k->kondisi_pulang), 'rujukan_ke' => $k->rujukan_ke, 'waktu_selesai' => self::waktu($k->waktu_selesai),
        ];
    }

    /** @return array<string, mixed> */
    public static function tagihan(Tagihan $t): array
    {
        $tagih = $t->jumlah - $t->diskon;

        return [
            'id' => $t->id, 'nomor' => $t->nomor, 'santri' => self::rujukan($t->santri), 'jenis' => $t->jenis->nama, 'periode' => $t->periode,
            'jumlah' => $t->jumlah, 'diskon' => $t->diskon, 'terbayar' => $t->terbayar, 'sisa' => max(0, $tagih - $t->terbayar),
            'tanggal' => self::tanggal($t->tanggal), 'jatuh_tempo' => self::tanggal($t->jatuh_tempo), 'status' => (string) self::nilai($t->status),
        ];
    }

    /** @return array<string, mixed> */
    public static function pembayaran(Pembayaran $p): array
    {
        return [
            'id' => $p->id, 'nomor' => $p->nomor, 'santri' => self::rujukan($p->santri), 'tanggal' => self::tanggal($p->tanggal), 'metode' => (string) self::nilai($p->metode),
            'jumlah' => $p->jumlah, 'jumlah_diterima' => $p->jumlah_diterima, 'titipan' => $p->titipan, 'status' => $p->status,
        ];
    }

    /** @return array<string, mixed> */
    public static function buktiTransfer(BuktiTransfer $b): array
    {
        return [
            'id' => $b->id, 'santri' => self::rujukan($b->santri), 'tujuan' => $b->tujuan, 'tanggal_transfer' => self::tanggal($b->tanggal_transfer),
            'jumlah_transfer' => $b->jumlah_transfer, 'bank_pengirim' => $b->bank_pengirim, 'nama_pengirim' => $b->nama_pengirim, 'sumber' => $b->sumber,
            'status' => (string) self::nilai($b->status), 'alasan_tolak' => $b->alasan_tolak, 'dibuat_pada' => self::waktu($b->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function gelombang(SpmbGelombang $g): array
    {
        return [
            'id' => $g->id, 'nama' => $g->nama, 'unit' => self::rujukan($g->unit), 'buka' => self::tanggal($g->buka), 'tutup' => self::tanggal($g->tutup),
            'pengumuman_pada' => self::tanggal($g->pengumuman_pada), 'kuota' => $g->kuota, 'biaya_daftar' => $g->biaya_daftar,
            'biaya_daftar_ulang' => $g->biaya_daftar_ulang, 'is_aktif' => $g->is_aktif, 'jumlah_pendaftar' => (int) ($g->getAttribute('pendaftar_count') ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public static function pendaftar(SpmbPendaftar $p, bool $kontak): array
    {
        return [
            'id' => $p->id, 'nomor' => $p->nomor, 'nama' => $p->nama, 'jk' => self::nilai($p->jk), 'tanggal_lahir' => self::tanggal($p->tanggal_lahir),
            'asal_sekolah' => $p->asal_sekolah, 'gelombang' => self::rujukan($p->gelombang), 'jalur' => self::rujukan($p->jalur),
            'status' => (string) self::nilai($p->status), 'nilai_akhir' => $p->nilai_akhir, 'peringkat' => $p->peringkat,
            'wali_nama' => $p->wali_nama, 'wali_phone' => $kontak ? $p->wali_phone : Masker::phone($p->wali_phone), 'kontak_dimasking' => ! $kontak,
            'santri_id' => $p->santri_id, 'didaftarkan_pada' => self::waktu($p->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function pengumuman(Pengumuman $p): array
    {
        return [
            'id' => $p->id, 'judul' => $p->judul, 'isi' => $p->isi, 'kanal' => $p->kanal, 'status' => (string) self::nilai($p->status),
            'tayang_mulai' => self::waktu($p->tayang_mulai), 'tayang_selesai' => self::waktu($p->tayang_selesai), 'jumlah_penerima' => $p->jumlah_penerima,
            'dikirim_pada' => self::waktu($p->dikirim_pada),
        ];
    }

    /** @return array<string, mixed> */
    public static function tiket(Tiket $t): array
    {
        return [
            'id' => $t->id, 'nomor' => $t->nomor, 'kategori' => $t->kategori, 'judul' => $t->judul, 'isi' => $t->isi, 'prioritas' => $t->prioritas,
            'status' => (string) self::nilai($t->status), 'dibuat_pada' => self::waktu($t->created_at), 'selesai_pada' => self::waktu($t->selesai_pada),
            'jumlah_balasan' => (int) ($t->getAttribute('balasan_count') ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public static function balasanTiket(TiketBalasan $b): array
    {
        return ['id' => $b->id, 'tiket_id' => $b->tiket_id, 'isi' => $b->isi, 'internal' => $b->internal, 'dibuat_pada' => self::waktu($b->created_at)];
    }

    /** @return array<string, mixed> */
    public static function pesan(Pesan $p): array
    {
        return ['id' => $p->id, 'pesan_thread_id' => (int) $p->getAttribute('pesan_thread_id'), 'isi' => (string) $p->getAttribute('isi'), 'dibuat_pada' => self::waktu($p->created_at)];
    }

    /** @return array<string, mixed> */
    public static function suratMasuk(SuratMasuk $s): array
    {
        return [
            'id' => $s->id, 'nomor_agenda' => $s->nomor_agenda, 'nomor_surat' => $s->nomor_surat, 'tanggal_surat' => self::tanggal($s->tanggal_surat),
            'tanggal_terima' => self::tanggal($s->tanggal_terima), 'pengirim' => $s->pengirim, 'perihal' => $s->perihal,
            'sifat' => (string) self::nilai($s->sifat), 'status' => (string) self::nilai($s->status),
        ];
    }

    /** @return array<string, mixed> */
    public static function suratKeluar(SuratKeluar $s): array
    {
        return [
            'id' => $s->id, 'nomor' => $s->nomor, 'kode' => $s->kode, 'tanggal' => self::tanggal($s->tanggal), 'tujuan' => $s->tujuan,
            'perihal' => $s->perihal, 'status' => (string) self::nilai($s->status), 'terbit_pada' => self::waktu($s->terbit_pada),
        ];
    }

    /** @return array<string, mixed> */
    public static function laporanKerusakan(LaporanKerusakan $l): array
    {
        return [
            'id' => $l->id, 'nomor' => $l->nomor, 'ruang' => self::rujukan($l->ruang), 'judul' => $l->judul, 'uraian' => $l->uraian,
            'prioritas' => (string) self::nilai($l->prioritas), 'status' => (string) self::nilai($l->status), 'target_selesai' => self::tanggal($l->target_selesai),
            'selesai_pada' => self::waktu($l->selesai_pada), 'dibuat_pada' => self::waktu($l->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function pegawai(Pegawai $p): array
    {
        return [
            'id' => $p->id, 'nama' => (string) $p->user->name, 'niy' => $p->niy, 'jenis' => (string) self::nilai($p->jenis),
            'status_kepegawaian' => (string) self::nilai($p->status_kepegawaian), 'unit' => self::rujukan($p->unit), 'jk' => self::nilai($p->jk), 'is_aktif' => $p->is_aktif,
        ];
    }

    /** @return array<string, mixed> */
    public static function berita(Berita $b): array
    {
        return ['id' => $b->id, 'judul' => $b->judul, 'slug' => $b->slug, 'ringkasan' => $b->ringkasan, 'status' => (string) self::nilai($b->status), 'terbit_pada' => self::waktu($b->terbit_pada)];
    }

    /** @return array<string, mixed> */
    public static function notifikasiPoll(NotifikasiOutbox $n): array
    {
        return [
            'id' => $n->id, 'jenis' => $n->jenis, 'tujuan' => $n->tujuan, 'penerima_nama' => $n->penerima_nama, 'subjek' => $n->subjek, 'isi' => $n->isi,
            'tautan' => $n->tautan, 'prioritas' => (string) self::nilai($n->prioritas), 'mode_uji' => $n->mode_uji, 'dibuat_pada' => self::waktu($n->created_at),
            'sewa_berakhir_pada' => (string) self::waktu(($n->diambil_pada ?? now())->copy()->addMinutes((int) config('nuqth.api.poll_sewa_menit', 10))),
        ];
    }

    /** @return array<string, mixed> */
    public static function notifikasiLog(NotifikasiOutbox $n): array
    {
        return [
            'id' => $n->id, 'jenis' => $n->jenis, 'tujuan' => Masker::phone($n->tujuan) ?? $n->tujuan, 'status' => (string) self::nilai($n->status),
            'percobaan' => $n->percobaan, 'diambil_pada' => self::waktu($n->diambil_pada), 'terkirim_pada' => self::waktu($n->terkirim_pada),
            'ref_penyedia' => $n->ref_penyedia, 'galat' => $n->error, 'dibuat_pada' => self::waktu($n->created_at),
        ];
    }
}
