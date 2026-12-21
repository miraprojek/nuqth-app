<?php

namespace App\Queries\Cbt;

use App\Enums\StatusUjian;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Queries\BentrokJadwal;
use App\Support\Cbt\JendelaSesi;
use Illuminate\Support\Facades\DB;

/**
 * Bentrok jadwal CBT per sesi (docs/referensi/cbt-an-naba.md §7.3): jadwal aktif lain yang memuat rombel yang sama,
 * atau rombel lain yang berbagi santri (pondok ↔ formal, 12B), dan jendela sesinya benar-benar tumpang tindih.
 * Dua mapel yang sesinya selang-seling tidak bentrok. Dibaca lintas unit, seperti BentrokJadwal.
 */
final class BentrokSesi
{
    public function __construct(private readonly BentrokJadwal $jadwal) {}

    /** @return list<string> */
    public function cari(Ujian $ujian): array
    {
        $kelas = $ujian->kelas()->with('kelasModel')->get()->mapWithKeys(fn (UjianKelas $uk): array => [$uk->kelas_id => $uk->kelasModel->nama])->all();
        $terkait = [];

        foreach ($kelas as $id => $nama) {
            $terkait[$id] = $nama;

            foreach ($this->jadwal->rombelBerbagiSantri($id) as $lain => $info) {
                $terkait[$lain] ??= "{$info['contoh']} ({$nama})";
            }
        }

        $jendela = JendelaSesi::untuk($ujian);
        $lain = Ujian::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKeyNot($ujian->id)->whereNotNull('bank_soal_id')
            ->where('status', StatusUjian::Terbit->value)->where('mulai', '<', $ujian->selesai)->where('selesai', '>', $ujian->mulai)
            ->whereIn('id', DB::table('ujian_kelas')->whereIn('kelas_id', array_keys($terkait))->select('ujian_id'))
            ->with(['mapel', 'kelas'])->get();
        $hasil = [];

        foreach ($lain as $u) {
            $pasangan = JendelaSesi::tumpangTindih($jendela, JendelaSesi::untuk($u));

            if ($pasangan === null) {
                continue;
            }

            $siapa = $terkait[$u->kelas->first(fn (UjianKelas $uk): bool => isset($terkait[$uk->kelas_id]))?->kelas_id] ?? '';
            $hasil[] = sprintf('Sesi %d (%s–%s) bentrok dengan sesi %d %s "%s" untuk %s.', $pasangan[0]['ke'], $pasangan[0]['mulai']->translatedFormat('d M H.i'), $pasangan[0]['selesai']->format('H.i'),
                $pasangan[1]['ke'], $u->mapel->nama, $u->judul, $siapa);
        }

        return $hasil;
    }
}
