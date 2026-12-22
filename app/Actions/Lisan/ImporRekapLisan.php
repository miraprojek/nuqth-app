<?php

namespace App\Actions\Lisan;

use App\Actions\Ujian\ImporNilaiTulis;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Support\Lisan\NilaiLisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Impor rekap nilai lisan dari blangko kertas untuk satu majelis (Tahap 12C-2, D-158): kolom "No Peserta" dan
 * "Nilai" (skala template). Nilai disimpan sebagai koreksi ketua beralasan "Impor rekap", jadi tetap terlihat asal-
 * usulnya dan tidak tertimpa hitung ulang. Hanya panitia (`ujian_lisan.kelola`). R1.
 *
 * Input: ujian_lisan_majelis_id, berkas (path sementara di disk local).
 */
final class ImporRekapLisan extends AksiLisan
{
    public function title(): string
    {
        return 'Impor rekap nilai lisan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $m = is_numeric($input['ujian_lisan_majelis_id'] ?? null) ? UjianLisanMajelis::query()->find((int) $input['ujian_lisan_majelis_id']) : null;

        return $m === null || $this->bolehEvent($actor, self::event($m->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_lisan_majelis_id' => ['required', 'integer', 'exists:ujian_lisan_majelis,id'],
            'berkas' => ['required', 'string', 'max:255', 'starts_with:'.ImporNilaiTulis::SEMENTARA.'/', 'ends_with:.xlsx'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $m = UjianLisanMajelis::query()->with(['event', 'pos'])->lockForUpdate()->findOrFail($input['ujian_lisan_majelis_id']);

        if ($m->final_pada !== null) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => 'Majelis sudah difinalkan.']);
        }

        self::pastikanBelumSelesai($m->event, 'ujian_lisan_majelis_id');
        $disk = Storage::disk(ImporNilaiTulis::DISK);

        if (! $disk->exists($input['berkas'])) {
            throw ValidationException::withMessages(['berkas' => 'Berkas unggahan tidak ditemukan.']);
        }

        $t = $m->pos->template_json;
        $giliran = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $m->id)->with('peserta:id,no_peserta')->get()
            ->keyBy(fn (UjianLisanGiliran $g): string => $g->peserta->no_peserta);
        $diubah = 0;

        foreach (ImporNilaiTulis::baca($disk->path($input['berkas'])) as $b) {
            $g = $giliran[$b['no']] ?? throw ValidationException::withMessages(['berkas' => "Baris {$b['baris']}: nomor peserta {$b['no']} bukan anggota majelis ini."]);

            if ($b['nilai'] === null) {
                continue;
            }

            if (! is_numeric($b['nilai']) || (float) $b['nilai'] < (int) $t['skala_min'] || (float) $b['nilai'] > (int) $t['skala_maks']) {
                throw ValidationException::withMessages(['berkas' => "Baris {$b['baris']}: nilai harus {$t['skala_min']}–{$t['skala_maks']}."]);
            }

            $g->forceFill(['koreksi_ketua' => round((float) $b['nilai'], 1), 'alasan_koreksi' => 'Impor rekap', 'kehadiran' => KehadiranUjian::Hadir, 'status' => StatusGiliran::Selesai]);
            NilaiLisan::hitung($g);
            $diubah++;
        }

        return ActionResult::ok(data: ['diubah' => $diubah], subject: $m, before: [], after: ['diubah' => $diubah], message: "{$diubah} nilai lisan diimpor.");
    }
}
