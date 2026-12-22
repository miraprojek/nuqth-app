<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianKepanitiaan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan susunan panitia event sekaligus (Tahap 12C-2). Sumber draf SK Panitia & Surat Tugas (nomor resmi di 12G). R1.
 *
 * Input: ujian_event_id, panitia[]: {pegawai_id, jabatan, seksi?, uraian?}.
 */
final class SimpanKepanitiaan extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan panitia event ujian';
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
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'panitia' => ['present', 'array', 'max:150'],
            'panitia.*.pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'panitia.*.jabatan' => ['required', 'string', 'max:80'],
            'panitia.*.seksi' => ['nullable', 'string', 'max:80'],
            'panitia.*.uraian' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);

        $kunci = [];

        foreach ($input['panitia'] as $i => $p) {
            $k = $p['pegawai_id'].'|'.mb_strtolower(trim((string) $p['jabatan']));

            if (isset($kunci[$k])) {
                throw ValidationException::withMessages(["panitia.{$i}.jabatan" => 'Satu orang tidak boleh tercatat dua kali pada jabatan yang sama.']);
            }

            $kunci[$k] = true;
        }

        $lama = UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->orderBy('urutan')->get()
            ->map(fn (UjianKepanitiaan $p): array => $p->only(['pegawai_id', 'jabatan', 'seksi']))->all();
        UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->delete();

        $baru = [];

        foreach (array_values($input['panitia']) as $i => $p) {
            $baris = ['pegawai_id' => (int) $p['pegawai_id'], 'jabatan' => trim((string) $p['jabatan']), 'seksi' => $p['seksi'] ?? null, 'uraian' => $p['uraian'] ?? null];
            UjianKepanitiaan::query()->create(['ujian_event_id' => $event->id, 'urutan' => $i, ...$baris]);
            $baru[] = array_diff_key($baris, ['uraian' => 1]);
        }

        return ActionResult::ok(data: ['jumlah' => count($baru)], subject: $event, before: ['panitia' => $lama], after: ['panitia' => $baru], message: count($baru).' panitia tersimpan.');
    }
}
