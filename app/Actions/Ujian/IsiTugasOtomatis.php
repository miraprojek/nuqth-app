<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianLisanPenguji;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugas;
use App\Models\UjianTugasPetugas;
use App\Support\Ujian\PembagiTugas;
use Illuminate\Validation\ValidationException;

/**
 * Isi petugas semua tugas ujian secara merata (Tahap 12C-2, D-159). Isian otomatis lama diganti; isian manual
 * dipertahankan. Pengawas & penguji hari itu dianggap sibuk kecuali tugas boleh dirangkap. R1.
 *
 * Input: ujian_event_id.
 */
final class IsiTugasOtomatis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi tugas ujian otomatis';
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
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        $tugas = UjianTugas::query()->where('ujian_event_id', $event->id)->get();

        if ($tugas->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Belum ada tugas yang didefinisikan.']);
        }

        UjianTugasPetugas::query()->whereIn('ujian_tugas_id', $tugas->modelKeys())->where('otomatis', true)->delete();
        $manual = UjianTugasPetugas::query()->whereIn('ujian_tugas_id', $tugas->modelKeys())->whereNotNull('pegawai_id')->get()
            ->groupBy(fn (UjianTugasPetugas $p): string => $p->ujian_tugas_id.'|'.$p->tanggal->toDateString());
        $sibuk = [];

        foreach (UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->get(['tanggal', 'pegawai_id']) as $p) {
            $sibuk[$p->tanggal->toDateString()][] = (int) $p->pegawai_id;
        }

        foreach (UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $event->id))->whereNotNull('pegawai_id')->get(['tanggal', 'pegawai_id']) as $p) {
            $sibuk[$p->tanggal->toDateString()][] = (int) $p->pegawai_id;
        }

        $kebutuhan = [];

        foreach ($tugas as $t) {
            foreach ($t->kebutuhan as $tanggal => $n) {
                $tetap = ($manual[$t->id.'|'.$tanggal] ?? collect())->pluck('pegawai_id')->map(fn ($id): int => (int) $id)->all();
                $kebutuhan[] = ['tugas' => $t->id, 'tanggal' => $tanggal, 'butuh' => (int) $n, 'jk' => $t->jk?->value, 'rangkap' => $t->boleh_rangkap, 'tetap' => $tetap];
            }
        }

        $calon = Pegawai::query()->withoutGlobalScopes()->whereIn('id', SusunPengawasOtomatis::calon($event))->get(['id', 'jk'])
            ->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->jk?->value])->all();
        $hasil = PembagiTugas::bagi($kebutuhan, $calon, $sibuk);

        foreach ($hasil as $h) {
            UjianTugasPetugas::query()->create(['ujian_tugas_id' => $h['tugas'], 'tanggal' => $h['tanggal'], 'pegawai_id' => $h['pegawai_id'], 'otomatis' => true]);
        }

        $kurang = array_sum(array_column($kebutuhan, 'butuh')) - array_sum(array_map(fn (array $k): int => count($k['tetap']), $kebutuhan)) - count($hasil);

        return ActionResult::ok(data: ['ditambah' => count($hasil), 'kurang' => $kurang], subject: $event, before: [], after: ['ditambah' => count($hasil)],
            warnings: $kurang > 0 ? ["{$kurang} kursi tugas belum terisi karena calon tidak cukup."] : [], message: count($hasil).' petugas diisi otomatis.');
    }
}
