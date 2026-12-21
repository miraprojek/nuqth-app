<?php

namespace App\Queries\Ujian;

use App\Enums\ModaUjian;
use App\Enums\PeranPenguji;
use App\Enums\StatusKelayakan;
use App\Enums\StatusNaskah;
use App\Models\AuditLog;
use App\Models\UjianEvent;
use App\Models\UjianKepanitiaan;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Models\UjianNaskah;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugas;
use App\Models\UjianTugasPetugas;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Facades\DB;

/**
 * Skor kesiapan event 0–100 % (Tahap 12C-2, D-150): daftar periksa berbobot sesuai moda, dinormalkan.
 * Tulis: peserta 10, kartu 5, jadwal 20, radar 15, kursi 10, pengawas 15, naskah 15, panitia 5, tugas 5.
 * Lisan: peserta 10, kartu 5, template 10, pos & ruang 15, kelompok 15, rotasi 20, penguji 20, tugas 5.
 *
 * @phpstan-type Butir array{kunci: string, label: string, bobot: int, rasio: float, ket: string}
 */
final class KesiapanEvent
{
    /** @return array{skor: int, butir: list<Butir>, radar: list<array{kode: string, tingkat: 'merah'|'kuning', pesan: string, jadwal_id: int|null}>} */
    public static function untuk(UjianEvent $event): array
    {
        $butir = [];
        $tambah = function (string $kunci, string $label, int $bobot, int $ada, int $total, string $ket) use (&$butir): void {
            $butir[] = ['kunci' => $kunci, 'label' => $label, 'bobot' => $bobot, 'rasio' => $total > 0 ? min(1, $ada / $total) : 0.0, 'ket' => $ket];
        };

        $peserta = $event->peserta()->where('status_kelayakan', '!=', StatusKelayakan::Ditangguhkan->value)->count();
        $tambah('peserta', 'Peserta terdaftar', 10, min(1, $peserta), 1, $peserta.' peserta');
        $kartu = AuditLog::query()->where('action', 'ujian.catat_cetak_kartu')->where('subject_type', $event->getMorphClass())->where('subject_id', $event->id)->exists();
        $tambah('kartu', 'Kartu peserta dicetak', 5, (int) $kartu, 1, $kartu ? 'Sudah dicetak' : 'Belum dicetak');

        $tulis = in_array($event->moda_utama, [ModaUjian::Tulis, ModaUjian::Campuran], true);
        $lisan = $event->moda_utama === ModaUjian::Lisan || ($event->moda_utama === ModaUjian::Campuran && UjianLisanPos::query()->where('ujian_event_id', $event->id)->exists());
        $radar = $tulis ? RadarUjian::untuk($event) : [];

        if ($tulis) {
            $semua = TataTulis::butir($event);
            $jadwal = $event->jadwalTulis()->get();
            $terjadwal = count(array_intersect(array_keys($semua), $jadwal->map(fn ($j): string => "{$j->mapel_id}-{$j->tingkat}")->all()));
            $tambah('jadwal', 'Jadwal tulis lengkap', 20, $terjadwal, count($semua), "{$terjadwal}/".count($semua).' mapel × tingkat');

            $merah = count(array_filter($radar, fn (array $t): bool => $t['tingkat'] === 'merah'));
            $tambah('radar', 'Radar tanpa bentrok merah', 15, $merah === 0 && $jadwal->isNotEmpty() ? 1 : 0, 1, $merah === 0 ? 'Bersih' : "{$merah} bentrok merah");

            $berkursi = $event->peserta()->whereNotNull('ruang_id')->count();
            $tambah('kursi', 'Peserta punya kursi', 10, $berkursi, $peserta, "{$berkursi}/{$peserta} peserta");

            $perlu = TataTulis::atur($event)['pengawas_per_ruang'];
            $ruangSesi = UjianRuangSesi::query()->where('ujian_event_id', $event->id)->pluck('id');
            $cukup = DB::query()->fromSub(UjianSesiPengawas::query()->whereIn('ujian_ruang_sesi_id', $ruangSesi)->where('status', 'bertugas')
                ->selectRaw('ujian_ruang_sesi_id, count(*) as n')->groupBy('ujian_ruang_sesi_id')->having('n', '>=', $perlu), 'x')->count();
            $tambah('pengawas', 'Pengawas tiap ruang-sesi', 15, $cukup, $ruangSesi->count(), "{$cukup}/{$ruangSesi->count()} ruang-sesi");

            $siap = UjianNaskah::query()->whereIn('ujian_tulis_jadwal_id', $jadwal->pluck('id'))->whereIn('status', [StatusNaskah::Disetujui->value, StatusNaskah::Digandakan->value])->count();
            $tambah('naskah', 'Naskah disetujui', 15, $siap, $jadwal->count(), "{$siap}/{$jadwal->count()} naskah");
        }

        if ($lisan) {
            $pos = UjianLisanPos::query()->where('ujian_event_id', $event->id)->get();
            $tambah('template', 'Template penilaian lisan', 10, $pos->isNotEmpty() ? 1 : 0, 1, $pos->isNotEmpty() ? 'Terpasang di pos' : 'Belum ada pos');
            $beruang = $pos->whereNotNull('ruang_id')->count();
            $tambah('pos', 'Pos lisan & ruangnya', 15, $beruang, max(1, $pos->count()), "{$beruang}/{$pos->count()} pos beruang");
            $berkelompok = $event->peserta()->whereNotNull('lisan_kelompok_id')->count();
            $tambah('kelompok', 'Peserta berkelompok', 15, $berkelompok, $peserta, "{$berkelompok}/{$peserta} peserta");

            $kelompok = $event->peserta()->whereNotNull('lisan_kelompok_id')->distinct()->count('lisan_kelompok_id');
            $perPos = $pos->groupBy(fn (UjianLisanPos $p): string => $p->jk->value)->map->count();
            $wajib = DB::table('ujian_lisan_kelompok as k')->where('k.ujian_event_id', $event->id)
                ->whereExists(fn ($q) => $q->from('ujian_event_peserta as p')->whereColumn('p.lisan_kelompok_id', 'k.id'))
                ->pluck('k.jk')->sum(fn (mixed $jk): int => (int) ($perPos[(string) $jk] ?? 0));
            $majelis = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->count();
            $tambah('rotasi', 'Rotasi pos tersusun', 20, $majelis, max(1, $wajib), "{$majelis}/{$wajib} majelis".($kelompok === 0 ? ' (kelompok belum ada)' : ''));

            $hari = UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->distinct()->get(['ujian_lisan_pos_id', 'tanggal']);
            $berketua = $hari->filter(fn (UjianLisanMajelis $m): bool => UjianLisanPenguji::query()->where('ujian_lisan_pos_id', $m->ujian_lisan_pos_id)
                ->whereDate('tanggal', $m->tanggal)->where('peran', PeranPenguji::Ketua->value)->exists())->count();
            $tambah('penguji', 'Ketua penguji tiap pos per hari', 20, $berketua, max(1, $hari->count()), "{$berketua}/{$hari->count()} pos-hari");
        }

        if (! $tulis && ! $lisan) {
            $cbt = $event->jadwalCbt()->count();
            $tambah('cbt', 'Jadwal CBT', 20, min(1, $cbt), 1, "{$cbt} jadwal");
        }

        $panitia = UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->count();
        $tambah('panitia', 'Panitia tersusun', 5, min(1, $panitia), 1, "{$panitia} orang");

        $kebutuhan = UjianTugas::query()->where('ujian_event_id', $event->id)->get()->sum(fn (UjianTugas $t): int => array_sum($t->kebutuhan));
        $terisi = UjianTugasPetugas::query()->whereIn('ujian_tugas_id', UjianTugas::query()->where('ujian_event_id', $event->id)->select('id'))->count();
        $tambah('tugas', 'Pembagian tugas', 5, $kebutuhan === 0 ? 1 : $terisi, max(1, $kebutuhan), $kebutuhan === 0 ? 'Tidak ada tugas tambahan' : "{$terisi}/{$kebutuhan} petugas");

        $bobot = array_sum(array_column($butir, 'bobot'));
        $nilai = array_sum(array_map(fn (array $b): float => $b['bobot'] * $b['rasio'], $butir));

        return ['skor' => (int) floor($nilai / max(1, $bobot) * 100), 'butir' => $butir, 'radar' => $radar];
    }
}
