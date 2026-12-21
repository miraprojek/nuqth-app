<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KejadianAmplop;
use App\Enums\StatusKelayakan;
use App\Models\UjianAmplop;
use App\Models\UjianAmplopLog;
use App\Support\Ujian\AksesNaskah;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Siapkan amplop naskah per jadwal × ruang (Tahap 12C-2, D-154): satu amplop berkode QR untuk setiap ruang yang berisi
 * peserta jadwal itu. Amplop baru langsung tercatat "disegel". Jumlah amplop yang masih tersegel diperbarui bila
 * penempatan berubah; amplop yang sudah diambil tidak disentuh. R1.
 *
 * Input: ujian_event_id.
 */
final class SiapkanAmplop extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Siapkan amplop naskah';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ($actor->isSystem() || $actor->can('ujian_event.kelola') || $actor->can('ujian_naskah.gandakan')) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        TataTulis::sinkronRuangSesi($event);

        $isi = DB::table('ujian_tulis_jadwal as j')->join('ujian_tulis_jadwal_kelas as jk', 'jk.ujian_tulis_jadwal_id', '=', 'j.id')
            ->join('ujian_event_peserta as p', fn ($q) => $q->on('p.kelas_id', '=', 'jk.kelas_id')->on('p.ujian_event_id', '=', 'j.ujian_event_id'))
            ->join('ujian_ruang_sesi as rs', fn ($q) => $q->on('rs.ujian_event_id', '=', 'j.ujian_event_id')->on('rs.tanggal', '=', 'j.tanggal')->on('rs.sesi_ke', '=', 'j.sesi_ke')->on('rs.ruang_id', '=', 'p.ruang_id'))
            ->where('j.ujian_event_id', $event->id)->whereNull('j.deleted_at')->where('p.status_kelayakan', '!=', StatusKelayakan::Ditangguhkan->value)
            ->groupBy('j.id', 'rs.id')->selectRaw('j.id as jadwal, rs.id as rs, count(*) as n')->get();

        if ($isi->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Belum ada peserta berkursi pada jadwal tulis. Susun jadwal dan tempatkan peserta dulu.']);
        }

        $baru = $diperbarui = 0;
        $pegawai = AksesNaskah::pegawaiId($actor);

        foreach ($isi as $x) {
            $amplop = UjianAmplop::query()->firstOrNew(['ujian_tulis_jadwal_id' => $x->jadwal, 'ujian_ruang_sesi_id' => $x->rs]);
            $n = (int) $x->n;

            if (! $amplop->exists) {
                $amplop->fill(['kode' => self::kode(), 'jumlah_naskah' => $n, 'jumlah_ljk' => $n, 'posisi' => KejadianAmplop::Disegel])->save();
                UjianAmplopLog::query()->create(['ujian_amplop_id' => $amplop->id, 'kejadian' => KejadianAmplop::Disegel->value, 'pegawai_id' => $pegawai,
                    'catatan' => "{$n} naskah", 'pada' => now(), 'created_by' => $actor->userId]);
                $baru++;
            } elseif ($amplop->posisi === KejadianAmplop::Disegel && $amplop->jumlah_naskah !== $n) {
                UjianAmplopLog::query()->create(['ujian_amplop_id' => $amplop->id, 'kejadian' => KejadianAmplop::Disegel->value, 'pegawai_id' => $pegawai,
                    'catatan' => "Disegel ulang: {$amplop->jumlah_naskah} → {$n} naskah", 'pada' => now(), 'created_by' => $actor->userId]);
                $amplop->update(['jumlah_naskah' => $n, 'jumlah_ljk' => $n]);
                $diperbarui++;
            }
        }

        return ActionResult::ok(data: ['baru' => $baru, 'diperbarui' => $diperbarui, 'total' => $isi->count()], subject: $event, before: [],
            after: ['baru' => $baru, 'diperbarui' => $diperbarui], message: "{$baru} amplop baru disiapkan; {$diperbarui} diperbarui.");
    }

    private static function kode(): string
    {
        do {
            $kode = Str::upper(Str::random(16));
        } while (UjianAmplop::query()->where('kode', $kode)->exists());

        return $kode;
    }
}
