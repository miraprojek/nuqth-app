<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Support\Lisan\PembagiKelompok;
use App\Support\Lisan\TataLisan;
use Illuminate\Validation\ValidationException;

/**
 * Susun kelompok ujian lisan merata (Tahap 12C-2, D-157) per putra/putri dengan ukuran sasaran. Menghapus kelompok &
 * rotasi lama; ditolak bila penilaian sudah berjalan. R1.
 *
 * Input: ujian_event_id, ukuran (2–60).
 */
final class SusunKelompok extends AksiLisan
{
    public function title(): string
    {
        return 'Susun kelompok ujian lisan';
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'ukuran' => ['required', 'integer', 'min:2', 'max:60']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);

        if (TataLisan::sudahMenilai($event->id)) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Penilaian lisan sudah berjalan; kelompok tidak bisa disusun ulang.']);
        }

        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->with('santri:id,jk')->orderBy('no_peserta')->get();

        if ($peserta->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Daftarkan peserta event lebih dulu.']);
        }

        $sebutan = TataLisan::atur($event)['sebutan'];
        $bagi = PembagiKelompok::bagi($peserta->map(fn (UjianEventPeserta $p): array => [
            'id' => $p->id, 'kelas_id' => $p->kelas_id, 'jk' => $p->santri->jk->value,
        ])->all(), (int) $input['ukuran']);

        UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->delete();
        UjianEventPeserta::query()->where('ujian_event_id', $event->id)->update(['lisan_kelompok_id' => null, 'lisan_urutan' => null]);
        UjianLisanKelompok::query()->where('ujian_event_id', $event->id)->delete();
        $urutan = 0;
        $ringkas = [];

        foreach ($bagi as $jk => $daftar) {
            foreach ($daftar as $i => $ids) {
                $k = UjianLisanKelompok::query()->create(['ujian_event_id' => $event->id, 'jk' => $jk, 'nama' => $sebutan[$jk].' '.($i + 1), 'urutan' => ++$urutan]);

                foreach ($ids as $n => $id) {
                    UjianEventPeserta::query()->whereKey($id)->update(['lisan_kelompok_id' => $k->id, 'lisan_urutan' => $n + 1]);
                }

                $ringkas[$k->nama] = count($ids);
            }
        }

        return ActionResult::ok(data: ['kelompok' => count($ringkas), 'peserta' => $peserta->count()], subject: $event, before: [], after: ['kelompok' => $ringkas],
            message: count($ringkas).' kelompok disusun untuk '.$peserta->count().' peserta. Susun ulang rotasi.');
    }
}
