<?php

namespace App\Support\Notifikasi;

use App\Accounting\Rupiah;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusKehadiran;
use App\Models\BuktiTransfer;
use App\Models\IzinSantri;
use App\Models\Pembayaran;
use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\UksKunjungan;
use Illuminate\Support\Carbon;

/**
 * Jembatan peristiwa fase sebelumnya → notifikasi bawaan (D-096). Dipanggil dari dalam Action (transaksi masih
 * terbuka): baris outbox ikut rollback bila Action gagal, pengiriman sesudah commit. Penerima wali hanya yang
 * `boleh_terima_notif`. Tidak pernah melempar galat ke Action pemanggil kecuali galat basis data.
 */
final class Peristiwa
{
    public static function uks(UksKunjungan $k): void
    {
        if ($k->kondisi_pulang === null) {
            return;
        }

        $k->loadMissing('santri');
        self::kirim('uks_kunjungan', Penerima::waliSantri($k->santri_id), [
            'nama_santri' => $k->santri->nama, 'kondisi' => mb_strtolower($k->kondisi_pulang->getLabel()), 'waktu' => now()->format('d/m/Y H.i'),
            'keterangan' => $k->prioritas ? 'Mohon segera menghubungi petugas UKS.' : '',
        ], ['prioritas' => $k->prioritas ? 'tinggi' : 'normal', 'kunci' => "uks:{$k->id}:{$k->kondisi_pulang->value}", 'sumber' => $k]);
    }

    public static function suratPanggilan(SuratPanggilan $s): void
    {
        $s->loadMissing('santri');

        foreach (Penerima::waliSantri($s->santri_id) as $p) {
            self::kirim('surat_panggilan_bk', [$p], ['nama_wali' => $p->nama, 'jadwal' => $s->jadwal_panggil->translatedFormat('l, d/m/Y H.i'),
                'tempat' => $s->tempat, 'nama_santri' => $s->santri->nama, 'nomor' => (string) $s->nomor], ['kunci' => "bk:{$s->id}", 'sumber' => $s]);
        }
    }

    public static function pembayaranDiterima(Pembayaran $p, Santri $santri): void
    {
        self::kirim('pembayaran_diterima', Penerima::waliSantri($santri), ['nama_santri' => $santri->nama, 'jumlah' => Rupiah::format($p->jumlah_diterima ?: $p->jumlah),
            'tanggal' => Carbon::parse($p->tanggal)->format('d/m/Y'), 'nomor' => $p->nomor], ['kunci' => "bayar:{$p->id}", 'sumber' => $p]);
    }

    public static function pembayaranDitolak(BuktiTransfer $b): void
    {
        $b->loadMissing('santri');
        self::kirim('pembayaran_ditolak', Penerima::waliSantri($b->santri_id), ['nama_santri' => $b->santri->nama, 'jumlah' => Rupiah::format($b->jumlah_transfer),
            'alasan' => (string) $b->alasan_tolak], ['kunci' => "bukti-tolak:{$b->id}", 'sumber' => $b]);
    }

    public static function izin(IzinSantri $i, bool $keluar): void
    {
        $i->loadMissing('santri');

        if ($keluar) {
            self::kirim('izin_pulang', Penerima::waliSantri($i->santri_id), ['nama_santri' => $i->santri->nama, 'jenis_izin' => mb_strtolower($i->jenis->getLabel()),
                'waktu' => ($i->aktual_keluar ?? now())->format('d/m/Y H.i'), 'rencana_kembali' => $i->rencana_kembali->format('d/m/Y H.i')],
                ['kunci' => "izin-keluar:{$i->id}", 'sumber' => $i]);

            return;
        }

        $telat = $i->menitTerlambat();
        self::kirim('izin_kembali', Penerima::waliSantri($i->santri_id), ['nama_santri' => $i->santri->nama, 'waktu' => ($i->aktual_kembali ?? now())->format('d/m/Y H.i'),
            'terlambat' => $telat > 0 ? "(terlambat {$telat} menit)" : ''], ['kunci' => "izin-kembali:{$i->id}", 'sumber' => $i]);
    }

    /**
     * Notifikasi ketidakhadiran (alpa/sakit) setelah absensi disimpan — sekali per santri/tanggal/status.
     *
     * @param  list<array<string, mixed>>  $entri
     */
    public static function absensi(string $kode, array $entri, string $tanggal, ?string $mapel = null): void
    {
        $tidakHadir = array_values(array_filter($entri, fn (array $e): bool => in_array($e['status'] ?? null, [StatusKehadiran::Alpa->value, StatusKehadiran::Sakit->value], true)));

        if ($tidakHadir === []) {
            return;
        }

        $santri = Santri::query()->withoutGlobalScopes()->whereIn('id', array_map(fn (array $e): int => (int) $e['santri_id'], $tidakHadir))->get()->keyBy('id');

        foreach ($tidakHadir as $e) {
            $s = $santri->get((int) $e['santri_id']);

            if ($s === null) {
                continue;
            }

            self::kirim($kode, Penerima::waliSantri($s), ['nama_santri' => $s->nama, 'status' => (string) $e['status'], 'mapel' => (string) $mapel,
                'tanggal' => Carbon::parse($tanggal)->format('d/m/Y')], ['kunci' => "{$kode}:{$s->id}:{$tanggal}:".md5((string) $mapel).":{$e['status']}"]);
        }
    }

    /**
     * Nilai baru difinalkan → dibundel per santri (D-096: maks. satu pesan per jendela bundel).
     *
     * @param  list<array{santri_id: int, nilai: float|int|string|null}>  $baris
     */
    public static function nilaiBaru(string $mapel, array $baris): void
    {
        $santri = Santri::query()->withoutGlobalScopes()->whereIn('id', array_column($baris, 'santri_id'))->get()->keyBy('id');

        foreach ($baris as $b) {
            $s = $santri->get((int) $b['santri_id']);

            if ($s === null || $b['nilai'] === null) {
                continue;
            }

            self::kirim('nilai_baru', Penerima::waliSantri($s), ['nama_santri' => $s->nama, 'baris' => "• {$mapel}: ".str_replace('.', ',', (string) round((float) $b['nilai'], 1))],
                ['bundel' => "nilai:{$s->id}", 'kunci' => "nilai:{$s->id}:".md5($mapel)]);
        }
    }

    public static function persetujuan(JenisPersetujuan $jenis, string $ringkasan, int $id): void
    {
        $izin = PutuskanPersetujuan::izinUntuk($jenis);
        self::kirim('persetujuan_internal', Penerima::pemegangIzin($izin), ['jenis' => mb_strtolower($jenis->getLabel()), 'judul' => $ringkasan], ['kunci' => "persetujuan:{$id}"]);
    }

    /**
     * @param  iterable<Penerima>  $penerima
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $opsi
     */
    private static function kirim(string $kode, iterable $penerima, array $data, array $opsi): void
    {
        app(Notifikasi::class)->kirim($kode, $penerima, $data, $opsi);
    }
}
