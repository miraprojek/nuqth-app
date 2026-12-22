<?php

namespace App\Queries\Ujian;

use App\Enums\KehadiranUjian;
use App\Enums\StatusPeserta;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianJenis;
use App\Models\UjianKelas;
use App\Models\UjianLisanGiliran;
use App\Models\UjianPeserta;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwalKelas;

/**
 * Nilai gabungan Tulis + Lisan + CBT per peserta × mapel rombel (Tahap 12C-2, D-161). Rata-rata berbobot hanya dari
 * moda yang memang diujikan untuk mapel itu (bobot dinormalkan); peserta tanpa nilai pada salah satu moda itu
 * "belum lengkap". Nilai tulis dipakai setelah dikunci, lisan setelah majelis final, CBT setelah esai dikoreksi.
 */
final class GabunganNilai
{
    public const MODA = ['tulis' => 'Tulis', 'lisan' => 'Lisan', 'cbt' => 'CBT'];

    /** @return array{tulis: int, lisan: int, cbt: int, komponen_nilai_id: int|null} */
    public static function atur(UjianEvent $event): array
    {
        $a = $event->atur('gabung', ['tulis' => 60, 'lisan' => 40, 'cbt' => 40, 'komponen_nilai_id' => null]);

        return ['tulis' => (int) $a['tulis'], 'lisan' => (int) $a['lisan'], 'cbt' => (int) $a['cbt'], 'komponen_nilai_id' => $a['komponen_nilai_id'] === null ? null : (int) $a['komponen_nilai_id']];
    }

    /**
     * Komponen nilai tujuan sinkron (Tahap 12D-1, D-167): pilihan tersimpan di event, selain itu menurut jenis event
     * (PTS/STS → `pts` = kolom ASTS KHS; PAS/SAS/Tahriri/Syafahi → `pas` = kolom ASAS). Null bila unit tak punya komponennya.
     */
    public static function komponenTujuan(UjianEvent $event): ?int
    {
        $tersimpan = self::atur($event)['komponen_nilai_id'];

        if ($tersimpan !== null) {
            return $tersimpan;
        }

        $kode = UjianJenis::query()->where('kode', $event->jenis_ujian)->first()?->setara->komponenBawaan() ?? 'pas';
        $id = KomponenNilai::query()->withoutGlobalScopes()->where('unit_id', $event->unit_id)->where('kode', $kode)
            ->whereNull('deleted_at')->where('is_aktif', true)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return list<array{mapel_kelas_id: int, mapel: string, kelas: string, moda: list<string>, catatan: list<string>, baris: list<array{santri_id: int, nama: string, tulis: float|null, lisan: float|null, cbt: float|null, gabungan: float|null, terkirim: bool}>}>
     */
    public static function hitung(UjianEvent $event): array
    {
        $bobot = self::atur($event);
        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->with('santri:id,nama')->get();
        $kelas = $peserta->pluck('kelas_id')->unique()->values();
        $mk = MapelKelas::query()->withoutGlobalScopes()->whereIn('kelas_id', $kelas)->with(['mapel:id,nama', 'kelas:id,nama'])->get();

        // Tulis: (mapel_kelas, peserta) → nilai; jadwal belum dikunci dicatat.
        $tulis = [];
        $tulisBelum = [];
        $jk = UjianTulisJadwalKelas::query()->whereHas('jadwal', fn ($q) => $q->where('ujian_event_id', $event->id))->with('jadwal:id,nilai_dikunci_pada')->get();
        $hasil = UjianTulisHasil::query()->whereIn('ujian_tulis_jadwal_id', $jk->pluck('ujian_tulis_jadwal_id'))->get()->groupBy('ujian_tulis_jadwal_id');

        foreach ($jk as $r) {
            $tulis[$r->mapel_kelas_id] ??= [];

            if ($r->jadwal->nilai_dikunci_pada === null) {
                $tulisBelum[$r->mapel_kelas_id] = true;

                continue;
            }

            foreach ($hasil[$r->ujian_tulis_jadwal_id] ?? [] as $h) {
                $sah = $h->nilai !== null && ! in_array($h->kehadiran, [KehadiranUjian::Izin, KehadiranUjian::Sakit, KehadiranUjian::Alpa], true) || $h->susulan_status === 'selesai';
                $tulis[$r->mapel_kelas_id][$h->ujian_event_peserta_id] = $sah && $h->nilai !== null ? ['n' => (float) $h->nilai, 'kirim' => $h->dikirim_ke_nilai_pada !== null] : null;
            }
        }

        // Lisan: (mapel, peserta) → nilai giliran final.
        $lisan = [];
        $lisanBelum = [];

        foreach (UjianLisanGiliran::query()->whereHas('majelis', fn ($q) => $q->where('ujian_event_id', $event->id))->with('majelis:id,ujian_lisan_pos_id,final_pada', 'majelis.pos:id,mapel_id')->get() as $g) {
            $mapel = $g->majelis->pos->mapel_id;
            $lisan[$mapel] ??= [];

            if ($g->majelis->final_pada === null) {
                $lisanBelum[$mapel] = true;
            }

            $lisan[$mapel][$g->ujian_event_peserta_id] = $g->majelis->final_pada !== null && $g->nilai !== null ? ['n' => (float) $g->nilai, 'kirim' => $g->dikirim_ke_nilai_pada !== null] : null;
        }

        // CBT: (mapel_kelas, santri) → nilai sesi selesai.
        $cbt = [];
        $cbtBelum = [];
        $ujian = Ujian::query()->withoutGlobalScopes()->where('ujian_event_id', $event->id)->pluck('id');

        foreach (UjianKelas::query()->whereIn('ujian_id', $ujian)->get(['ujian_id', 'kelas_id', 'mapel_kelas_id']) as $uk) {
            $cbt[$uk->mapel_kelas_id] ??= [];

            foreach (UjianPeserta::query()->where('ujian_id', $uk->ujian_id)->where('kelas_id', $uk->kelas_id)->get(['santri_id', 'status', 'nilai', 'perlu_koreksi', 'dikirim_ke_nilai_pada']) as $p) {
                if ($p->perlu_koreksi) {
                    $cbtBelum[$uk->mapel_kelas_id] = true;
                }

                $selesai = in_array($p->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true) && ! $p->perlu_koreksi && $p->nilai !== null;
                $cbt[$uk->mapel_kelas_id][$p->santri_id] = $selesai ? ['n' => (float) $p->nilai, 'kirim' => $p->dikirim_ke_nilai_pada !== null] : null;
            }
        }

        $hasilAkhir = [];

        foreach ($mk as $m) {
            $moda = array_values(array_filter([
                isset($tulis[$m->id]) ? 'tulis' : null, isset($lisan[$m->mapel_id]) ? 'lisan' : null, isset($cbt[$m->id]) ? 'cbt' : null,
            ]));

            if ($moda === []) {
                continue;
            }

            $catatan = array_values(array_filter([
                isset($tulisBelum[$m->id]) ? 'Nilai tulis belum dikunci.' : null,
                isset($lisanBelum[$m->mapel_id]) ? 'Ada majelis lisan yang belum final.' : null,
                isset($cbtBelum[$m->id]) ? 'Ada esai CBT yang belum dikoreksi.' : null,
            ]));
            $baris = [];

            foreach ($peserta->where('kelas_id', $m->kelas_id) as $p) {
                $nilai = [
                    'tulis' => in_array('tulis', $moda, true) ? ($tulis[$m->id][$p->id] ?? null) : null,
                    'lisan' => in_array('lisan', $moda, true) ? ($lisan[$m->mapel_id][$p->id] ?? null) : null,
                    'cbt' => in_array('cbt', $moda, true) ? ($cbt[$m->id][$p->santri_id] ?? null) : null,
                ];
                $lengkap = array_reduce($moda, fn (bool $ok, string $x): bool => $ok && $nilai[$x] !== null, true);
                $total = array_sum(array_map(fn (string $x): int => $bobot[$x], $moda));
                $gabung = $lengkap && $total > 0 ? round(array_sum(array_map(fn (string $x): float => $nilai[$x]['n'] * $bobot[$x], $moda)) / $total, 2) : null;

                $baris[] = ['santri_id' => $p->santri_id, 'nama' => $p->santri->nama, 'tulis' => $nilai['tulis']['n'] ?? null, 'lisan' => $nilai['lisan']['n'] ?? null,
                    'cbt' => $nilai['cbt']['n'] ?? null, 'gabungan' => $gabung,
                    'terkirim' => $lengkap && array_reduce($moda, fn (bool $ok, string $x): bool => $ok && $nilai[$x]['kirim'], true)];
            }

            $hasilAkhir[] = ['mapel_kelas_id' => $m->id, 'mapel' => $m->mapel->nama, 'kelas' => $m->kelas->nama, 'moda' => $moda, 'catatan' => $catatan, 'baris' => $baris];
        }

        return $hasilAkhir;
    }
}
