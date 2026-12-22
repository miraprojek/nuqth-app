<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianEvent;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Queries\Ujian\PetugasUjian;
use App\Support\Ujian\PembagiPengawas;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bagi pengawas ruang dan cadangan secara merata (Tahap 12C-2, D-152). Ruang-sesi disinkronkan dulu dari jadwal dan
 * kursi. Penugasan terkunci (diisi manual) dan yang sudah hadir tidak digeser. Jalankan dengan dry_run untuk pratinjau. R1.
 *
 * Input: ujian_event_id, ulang? (true = bagi ulang yang tidak terkunci; false = hanya isi kekurangan).
 */
final class SusunPengawasOtomatis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Susun pengawas ujian otomatis';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'ulang' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        $ulang = (bool) ($input['ulang'] ?? true);
        $ruangSesi = TataTulis::sinkronRuangSesi($event);

        if ($ruangSesi->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Belum ada ruang-sesi. Susun jadwal tulis dan tempatkan peserta lebih dulu.']);
        }

        $atur = TataTulis::atur($event);
        $calon = self::calon($event);

        if ($ulang) {
            UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->where('dikunci', false)->whereNull('hadir_pada')->where('status', 'bertugas')->delete();
        }

        $kunciSlot = fn (string $tanggal, int $sesi): string => "{$tanggal}|{$sesi}";
        $tetap = UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->where('status', 'bertugas')->get()
            ->map(fn (UjianSesiPengawas $t): array => ['slot' => $kunciSlot($t->tanggal->toDateString(), $t->sesi_ke), 'ruang' => $t->ujian_ruang_sesi_id, 'pegawai' => $t->pegawai_id])->all();
        $hindari = self::pengampuPerRuang($event);
        $slot = [];

        foreach ($ruangSesi->groupBy(fn (UjianRuangSesi $r): string => $kunciSlot($r->tanggal->toDateString(), $r->sesi_ke)) as $kunci => $daftar) {
            $slot[] = [
                'kunci' => $kunci, 'tanggal' => $daftar->first()->tanggal->toDateString(),
                'mulai' => (int) $daftar->min(fn (UjianRuangSesi $r): int => $r->mulai->getTimestamp()), 'selesai' => (int) $daftar->max(fn (UjianRuangSesi $r): int => $r->selesai->getTimestamp()),
                'ruang' => $daftar->map(fn (UjianRuangSesi $r): array => ['id' => $r->id, 'perlu' => $atur['pengawas_per_ruang'], 'hindari' => $hindari[$r->id] ?? []])->values()->all(),
                'cadangan' => $atur['cadangan_per_sesi'],
            ];
        }

        $sibuk = [];

        foreach (PetugasUjian::sibuk($event->tanggal_mulai->toDateString(), $event->tanggal_selesai->toDateString()) as $s) {
            if (str_starts_with($s['orang'], 'p') && ($s['event_id'] !== $event->id || $s['jenis'] !== 'tulis')) {
                $sibuk[(int) substr($s['orang'], 1)][] = [$s['mulai']->getTimestamp(), $s['selesai']->getTimestamp()];
            }
        }

        $hasil = (new PembagiPengawas)->bagi($slot, $calon, $sibuk, $tetap, $atur['maks_sesi_hari']);
        $perKunci = array_column($slot, null, 'kunci');

        foreach ($hasil['tugas'] as $t) {
            [$tanggal, $sesi] = explode('|', $t['slot']);
            UjianSesiPengawas::query()->create(['ujian_event_id' => $event->id, 'tanggal' => $tanggal, 'sesi_ke' => (int) $sesi,
                'ujian_ruang_sesi_id' => $t['ruang'], 'pegawai_id' => $t['pegawai'], 'status' => 'bertugas', 'dikunci' => false]);
        }

        $semua = [...$tetap, ...$hasil['tugas']];
        $selisih = PembagiPengawas::selisih($semua, $calon);
        $kurang = count($hasil['kurang']);

        return ActionResult::ok(
            data: ['ditugaskan' => count($hasil['tugas']), 'tetap' => count($tetap), 'kurang' => $hasil['kurang'], 'selisih_beban' => $selisih, 'ruang_sesi' => $ruangSesi->count(), 'sesi' => count($perKunci)],
            subject: $event,
            before: [],
            after: ['ditugaskan' => count($hasil['tugas']), 'kurang' => $kurang, 'selisih_beban' => $selisih, 'ulang' => $ulang],
            warnings: $kurang > 0 ? ["{$kurang} kursi pengawas belum terisi: calon kurang atau semua bentrok. Tambah pegawai, longgarkan batas harian, atau isi manual."] : [],
            message: count($hasil['tugas'])." penugasan dibuat; selisih beban {$selisih}.",
        );
    }

    /** @return list<int> pegawai aktif unit event (dan pegawai lintas unit) yang boleh mengawas */
    public static function calon(UjianEvent $event): array
    {
        return Pegawai::query()->withoutGlobalScopes()->where('is_aktif', true)->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('unit_id', $event->unit_id)->orWhereNull('unit_id'))
            ->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /** @return array<int, list<int>> ruang-sesi → pengampu mapel yang diuji di ruang itu pada sesi itu */
    public static function pengampuPerRuang(UjianEvent $event): array
    {
        $hasil = [];
        $baris = DB::table('ujian_ruang_sesi as rs')
            ->join('ujian_tulis_jadwal as j', fn ($q) => $q->on('j.ujian_event_id', '=', 'rs.ujian_event_id')->on('j.tanggal', '=', 'rs.tanggal')->on('j.sesi_ke', '=', 'rs.sesi_ke'))
            ->join('ujian_tulis_jadwal_kelas as jk', 'jk.ujian_tulis_jadwal_id', '=', 'j.id')->join('mapel_kelas as mk', 'mk.id', '=', 'jk.mapel_kelas_id')
            ->where('rs.ujian_event_id', $event->id)->whereNull('j.deleted_at')->whereNotNull('mk.pegawai_id')
            ->whereExists(fn ($q) => $q->from('ujian_event_peserta as p')->whereColumn('p.ujian_event_id', 'rs.ujian_event_id')->whereColumn('p.ruang_id', 'rs.ruang_id')->whereColumn('p.kelas_id', 'jk.kelas_id'))
            ->distinct()->get(['rs.id', 'mk.pegawai_id']);

        foreach ($baris as $x) {
            $hasil[(int) $x->id][] = (int) $x->pegawai_id;
        }

        return $hasil;
    }
}
