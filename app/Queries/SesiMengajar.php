<?php

namespace App\Queries;

use App\Enums\StatusSantri;
use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\PenugasanPengganti;
use App\Models\Santri;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Sesi yang diajar seorang ustadz pada satu tanggal: jadwal yang ia ampu ditambah sesi yang
 * ia gantikan (SPEC §8.1 dasbor ustadz: "kelas belum diabsen, jurnal belum diisi").
 *
 * Dibaca tanpa global scope: hak ditentukan oleh kepemilikan jadwal, bukan cakupan unit.
 */
final class SesiMengajar
{
    /**
     * @return Collection<int, array{jadwal: Jadwal, pengganti: PenugasanPengganti|null, digantikan: PenugasanPengganti|null, jumlah_santri: int, tercatat: int, jurnal: bool}>
     */
    public function untukPegawai(int $pegawaiId, CarbonInterface $tanggal): Collection
    {
        $hari = $tanggal->isoWeekday();
        $tgl = $tanggal->toDateString();

        $penugasan = PenugasanPengganti::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereDate('tanggal', $tgl)->get();
        $diganti = $penugasan->filter(fn (PenugasanPengganti $p): bool => $p->pegawai_pengganti_id === $pegawaiId)->keyBy('jadwal_id');
        $semuaPenugasan = $penugasan->keyBy('jadwal_id');

        $jadwal = Jadwal::query()->withoutGlobalScopes()
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()->with('unit'), 'mapelKelas' => fn ($q) => $q->withoutGlobalScopes()->with('mapel'), 'jamPelajaran'])
            ->where(function ($q) use ($pegawaiId, $hari, $diganti): void {
                $q->where(fn ($w) => $w->where('hari', $hari)->whereHas('mapelKelas', fn ($m) => $m->withoutGlobalScopes()->where('pegawai_id', $pegawaiId)))
                    ->orWhereIn('id', $diganti->keys()->all());
            })
            ->whereHas('kelas', fn ($k) => $k->withoutGlobalScopes()->whereNull('deleted_at')->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
            ->get()
            ->sortBy(fn (Jadwal $j): string => $j->jamPelajaran->mulai)
            ->values();

        $ids = $jadwal->pluck('id')->all();
        $tercatat = AbsensiSesi::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereIn('jadwal_id', $ids)->whereDate('tanggal', $tgl)
            ->selectRaw('jadwal_id, count(*) as n')->groupBy('jadwal_id')->pluck('n', 'jadwal_id');
        $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereIn('jadwal_id', $ids)->whereDate('tanggal', $tgl)->pluck('jadwal_id')->flip();
        $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
            ->whereIn('kelas_id', $jadwal->pluck('kelas_id')->unique()->all())
            ->selectRaw('kelas_id, count(*) as n')->groupBy('kelas_id')->pluck('n', 'kelas_id');

        return $jadwal->map(fn (Jadwal $j): array => [
            'jadwal' => $j,
            'pengganti' => $diganti->get($j->id),
            'digantikan' => ($p = $semuaPenugasan->get($j->id)) !== null && $p->pegawai_pengganti_id !== $pegawaiId ? $p : null,
            'jumlah_santri' => (int) ($santri[$j->kelas_id] ?? 0),
            'tercatat' => (int) ($tercatat[$j->id] ?? 0),
            'jurnal' => isset($jurnal[$j->id]),
        ]);
    }

    /** Pegawai ini pengampu jadwal atau pengganti yang ditugaskan pada tanggal itu. */
    public function boleh(?int $pegawaiId, Jadwal $jadwal, CarbonInterface $tanggal): bool
    {
        if ($pegawaiId === null) {
            return false;
        }

        $pengampu = $jadwal->mapelKelas()->withoutGlobalScopes()->value('pegawai_id');

        if ((int) $pengampu === $pegawaiId) {
            return true;
        }

        return PenugasanPengganti::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('jadwal_id', $jadwal->id)
            ->whereDate('tanggal', $tanggal->toDateString())
            ->where('pegawai_pengganti_id', $pegawaiId)
            ->exists();
    }

    /** Penugasan pengganti yang berlaku untuk sesi ini pada tanggal itu. */
    public function penugasan(Jadwal $jadwal, CarbonInterface $tanggal): ?PenugasanPengganti
    {
        return PenugasanPengganti::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('jadwal_id', $jadwal->id)
            ->whereDate('tanggal', $tanggal->toDateString())
            ->first();
    }
}
