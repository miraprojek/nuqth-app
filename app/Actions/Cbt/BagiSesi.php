<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianPeserta;
use App\Support\Cbt\JendelaSesi;
use App\Support\Cbt\PesertaJadwal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membagi peserta rata per ruang ke tiap sesi, atau memindahkan peserta tertentu ke satu sesi (`peserta_ids` + `sesi_ke`).
 * Peserta yang sudah mulai mengerjakan tidak pernah dipindahkan. R1.
 */
final class BagiSesi extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Bagi peserta ke sesi CBT';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ujian_id' => ['required', 'integer', self::jadwalAda()],
            'peserta_ids' => ['sometimes', 'array', 'min:1', 'max:1000'],
            'peserta_ids.*' => ['integer', 'distinct', Rule::exists('ujian_peserta', 'id')->where('ujian_id', self::id($input, 'ujian_id') ?? 0)],
            'sesi_ke' => ['required_with:peserta_ids', 'integer', 'min:1', 'max:'.JendelaSesi::MAKS],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);

        if (! isset($input['peserta_ids'])) {
            $n = PesertaJadwal::bagi($ujian, ulang: true);

            return ActionResult::ok(data: ['dibagi' => $n], subject: $ujian, before: [], after: ['dibagi' => $n], message: "{$n} peserta dibagi rata ke ".count(JendelaSesi::untuk($ujian)).' sesi.');
        }

        if (JendelaSesi::ke($ujian, (int) $input['sesi_ke']) === null) {
            throw ValidationException::withMessages(['sesi_ke' => 'Sesi itu tidak ada di jadwal ini.']);
        }

        // Hitung dulu: MySQL hanya melaporkan baris yang nilainya berubah.
        $bebas = UjianPeserta::query()->whereIn('id', $input['peserta_ids'])->where('status', StatusPeserta::Belum->value);
        $n = (clone $bebas)->count();
        $bebas->update(['sesi_ke' => (int) $input['sesi_ke']]);
        $tetap = count($input['peserta_ids']) - $n;

        return ActionResult::ok(
            data: ['dipindah' => $n, 'tetap' => $tetap],
            subject: $ujian,
            before: [],
            after: ['peserta_ids' => $input['peserta_ids'], 'sesi_ke' => (int) $input['sesi_ke'], 'dipindah' => $n],
            warnings: $tetap > 0 ? ["{$n} peserta dipindah; {$tetap} sudah mulai mengerjakan, jadi tetap di sesinya."] : [],
            message: "{$n} peserta dipindah ke sesi {$input['sesi_ke']}.",
        );
    }
}
