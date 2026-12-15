<?php

namespace App\Actions\Komunikasi\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Alumni;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Support\Str;

/**
 * Kirim tautan tracer study bertoken ke alumni (D-102): token acak 40 karakter, hanya hash SHA-256 yang disimpan,
 * berlaku `tracer.masa_berlaku_hari`; kirim ulang memutar token (tautan lama mati). Token tidak pernah masuk
 * audit/hasil (hanya diteruskan ke antrean pesan). R2: pesan massal ke luar. Input: alumni_ids[] | angkatan
 */
final class KirimTautanTracer extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Kirim tautan tracer study';
    }

    public function permission(): string
    {
        return 'alumni.tracer';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function rules(array $input): array
    {
        return [
            'alumni_ids' => ['required_without:angkatan', 'nullable', 'array', 'max:2000'],
            'alumni_ids.*' => ['integer', 'exists:alumni,id'],
            'angkatan' => ['required_without:alumni_ids', 'nullable', 'integer'],
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $alumni = Alumni::query()->when(isset($input['alumni_ids']), fn ($q) => $q->whereIn('id', $input['alumni_ids']))
            ->when(! isset($input['alumni_ids']), fn ($q) => $q->where('angkatan', (int) $input['angkatan']))->lockForUpdate()->get();
        $hari = (int) pengaturan('tracer.masa_berlaku_hari', 60);
        $dikirim = 0;
        $tanpaKontak = 0;

        foreach ($alumni as $a) {
            if (blank($a->phone) && blank($a->email)) {
                $tanpaKontak++;

                continue;
            }

            $token = Str::random(40);
            $a->forceFill(['tracer_token_hash' => self::hashToken($token), 'tracer_token_kedaluwarsa' => now()->addDays($hari), 'tracer_dikirim_pada' => now()])->save();
            $tautan = route('tracer.isi', ['token' => $token]);
            $dikirim += $this->notifikasi->kirim('tracer_alumni', [Penerima::alumni($a)],
                ['nama' => $a->nama, 'tautan' => $tautan, 'kedaluwarsa' => $a->tracer_token_kedaluwarsa?->format('d/m/Y')],
                ['kunci' => 'tracer:'.$a->id.':'.substr(self::hashToken($token), 0, 12), 'tautan' => $tautan]) > 0 ? 1 : 0;
        }

        return ActionResult::ok(data: ['dikirim' => $dikirim, 'tanpa_kontak' => $tanpaKontak], before: [], after: ['tracer_dikirim' => $dikirim, 'tanpa_kontak' => $tanpaKontak],
            warnings: $tanpaKontak > 0 ? ["{$tanpaKontak} alumni tidak memiliki nomor/email."] : [], message: "Tautan tracer dikirim ke {$dikirim} alumni.");
    }
}
