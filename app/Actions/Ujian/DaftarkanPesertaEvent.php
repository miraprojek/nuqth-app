<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Support\Ujian\NomorPeserta;
use App\Support\Ujian\QrPeserta;
use Illuminate\Validation\ValidationException;

/**
 * Daftarkan santri aktif dari semua rombel event dan beri nomor peserta, QR, serta kode akses (D-144). R1. Aman diulang:
 * hanya santri yang belum terdaftar yang ditambahkan. Santri dengan dua rombel tetap mendapat satu kartu.
 *
 * Input: ujian_event_id.
 */
final class DaftarkanPesertaEvent extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Daftarkan peserta event ujian';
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
        // Kunci baris event: dua klik bersamaan tidak boleh memakai nomor urut yang sama.
        $event = UjianEvent::query()->withoutGlobalScopes()->with(['unit', 'tahunAjaran', 'kelas'])->lockForUpdate()->findOrFail($input['ujian_event_id']);
        self::pastikanBelumSelesai($event);

        if ($event->kelas->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Event ini belum punya rombel peserta.']);
        }

        $sudah = $event->peserta()->pluck('id', 'santri_id')->all();
        $urut = count($sudah);
        $baru = 0;

        // Rombel pondok lebih dulu: santri dua rombel tercatat di rombel utamanya.
        foreach ($event->kelas->sortBy(fn (Kelas $k): string => sprintf('%d|%03d|%s', $k->tipe_rombel === TipeRombel::PondokTmi ? 0 : 1, $k->tingkat, $k->nama)) as $kelas) {
            $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->anggotaRombel($kelas->id)
                ->where('status', StatusSantri::Aktif->value)->orderBy('nama')->orderBy('id')->pluck('id');

            foreach ($santri as $id) {
                if (isset($sudah[$id])) {
                    continue;
                }

                $sudah[$id] = true;
                $baru++;
                UjianEventPeserta::query()->create([
                    'ujian_event_id' => $event->id,
                    'santri_id' => (int) $id,
                    'kelas_id' => $kelas->id,
                    'no_peserta' => NomorPeserta::buat($event, $kelas, ++$urut),
                    'qr_acak' => QrPeserta::acakBaru(),
                    'kode_akses' => TerbitkanUjian::acak(6),
                    'status_kelayakan' => StatusKelayakan::Layak,
                ]);
            }
        }

        return ActionResult::ok(
            data: ['baru' => $baru, 'total' => $urut],
            subject: $event,
            before: [],
            after: ['peserta_baru' => $baru, 'total' => $urut],
            message: $baru === 0 ? 'Semua '.istilah('santri').' rombel event sudah terdaftar.' : "{$baru} peserta didaftarkan (total {$urut}).",
        );
    }
}
