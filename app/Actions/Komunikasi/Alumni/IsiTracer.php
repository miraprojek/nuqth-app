<?php

namespace App\Actions\Komunikasi\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KegiatanAlumni;
use App\Models\Alumni;
use App\Models\TracerRespon;
use Illuminate\Validation\Rule;

/**
 * Isi tracer study dari halaman publik `/tracer/{token}` (tanpa login). Satu respon per alumni per periode
 * (tahun); token hangus setelah dipakai. Profil alumni (kegiatan/instansi/kota, opt-in direktori) ikut diperbarui. R1.
 */
final class IsiTracer extends Action
{
    public const PENGHASILAN = ['<1jt' => '< Rp1 juta', '1-3jt' => 'Rp1–3 juta', '3-5jt' => 'Rp3–5 juta', '5-10jt' => 'Rp5–10 juta', '>10jt' => '> Rp10 juta', 'tidak' => 'Tidak ingin menyebutkan'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi tracer study';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return filled($input['token'] ?? null);
    }

    public function rules(array $input): array
    {
        return [
            'token' => ['required', 'string', 'size:40'],
            'kegiatan' => ['required', Rule::enum(KegiatanAlumni::class)],
            'instansi' => ['nullable', 'string', 'max:191'],
            'kota' => ['nullable', 'string', 'max:100'],
            'relevansi' => ['required', 'integer', 'between:1,5'],
            'kepuasan' => ['required', 'integer', 'between:1,5'],
            'rentang_penghasilan' => ['nullable', Rule::in(array_keys(self::PENGHASILAN))],
            'saran' => ['nullable', 'string', 'max:2000'],
            'tampil_direktori' => ['sometimes', 'boolean'],
        ];
    }

    public static function alumniDariToken(string $token): ?Alumni
    {
        $a = Alumni::query()->where('tracer_token_hash', KirimTautanTracer::hashToken($token))->first();

        return $a !== null && $a->tracer_token_kedaluwarsa !== null && $a->tracer_token_kedaluwarsa->isFuture() ? $a : null;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = self::alumniDariToken((string) $input['token']);

        if ($a === null) {
            return ActionResult::rejected('Tautan tidak berlaku atau sudah kedaluwarsa.');
        }

        $periode = (int) now()->format('Y');
        $r = TracerRespon::query()->updateOrCreate(['alumni_id' => $a->id, 'periode' => $periode],
            array_intersect_key($input, array_flip(['kegiatan', 'instansi', 'kota', 'relevansi', 'kepuasan', 'rentang_penghasilan', 'saran'])));
        $a->forceFill(['kegiatan' => $input['kegiatan'], 'instansi' => $input['instansi'] ?? $a->instansi, 'kota' => $input['kota'] ?? $a->kota,
            'tampil_direktori' => (bool) ($input['tampil_direktori'] ?? $a->tampil_direktori), 'tracer_token_hash' => null, 'tracer_token_kedaluwarsa' => null])->save();

        return ActionResult::ok(data: ['id' => $r->id], subject: $r, before: [], after: ['alumni_id' => $a->id, 'periode' => $periode, 'kegiatan' => $input['kegiatan']],
            message: 'Jazakumullah khairan, jawaban Anda tersimpan.');
    }
}
