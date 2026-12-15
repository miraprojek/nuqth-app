<?php

namespace App\Actions\Komunikasi\Survei;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Models\SurveiRespon;
use App\Models\User;

/**
 * Isi survei (satu orang satu respon). Survei anonim menyimpan hanya HMAC identitas (tanpa user_id) agar
 * tidak bisa dilacak balik. R1. Input: survei_id, jawaban{pertanyaan_id: nilai|array}
 */
final class IsiSurvei extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi survei';
    }

    public function permission(): string
    {
        return 'survei.isi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->userId === null || ! parent::authorize($actor, $input)) {
            return false;
        }

        $peran = (array) (Survei::query()->find(self::id($input, 'survei_id'))?->target['peran'] ?? []);
        $user = User::query()->find($actor->userId);

        return $user !== null && ($peran === [] || $user->hasAnyRole($peran));
    }

    public function rules(array $input): array
    {
        return ['survei_id' => ['required', 'integer', 'exists:survei,id'], 'jawaban' => ['required', 'array']];
    }

    public static function hashResponden(int $surveiId, int $userId): string
    {
        return hash_hmac('sha256', "survei:{$surveiId}:{$userId}", (string) config('app.key'));
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = Survei::query()->with('pertanyaan')->findOrFail((int) $input['survei_id']);

        if ($s->status !== StatusLayanan::Dibuka || ($s->selesai !== null && $s->selesai->endOfDay()->isPast())) {
            return ActionResult::rejected('Survei tidak sedang dibuka.');
        }

        $hash = self::hashResponden($s->id, (int) $actor->userId);

        if (SurveiRespon::query()->where('survei_id', $s->id)->where('responden_hash', $hash)->exists()) {
            return ActionResult::rejected('Anda sudah mengisi survei ini.');
        }

        $jawaban = (array) $input['jawaban'];
        $simpan = [];

        foreach ($s->pertanyaan as $p) {
            $nilai = $jawaban[$p->id] ?? $jawaban[(string) $p->id] ?? null;
            $kosong = $nilai === null || $nilai === '' || $nilai === [];

            if ($kosong) {
                if ($p->wajib) {
                    return ActionResult::rejected("Pertanyaan \"{$p->teks}\" wajib diisi.");
                }

                continue;
            }

            $sah = match ($p->jenis) {
                'pilihan' => is_string($nilai) && in_array($nilai, (array) $p->opsi, true),
                'ganda' => is_array($nilai) && array_diff($nilai, (array) $p->opsi) === [],
                'skala' => is_numeric($nilai) && (int) $nilai >= 1 && (int) $nilai <= 5,
                default => is_string($nilai) && mb_strlen($nilai) <= 2000,
            };

            if (! $sah) {
                return ActionResult::rejected("Jawaban untuk \"{$p->teks}\" tidak valid.");
            }

            $simpan[$p->id] = is_array($nilai) ? json_encode(array_values($nilai), JSON_UNESCAPED_UNICODE) : (string) $nilai;
        }

        $r = SurveiRespon::query()->create(['survei_id' => $s->id, 'responden_hash' => $hash, 'user_id' => $s->anonim ? null : $actor->userId, 'tanggal' => today()]);

        foreach ($simpan as $pid => $nilai) {
            SurveiJawaban::query()->create(['survei_respon_id' => $r->id, 'survei_pertanyaan_id' => $pid, 'nilai' => $nilai]);
        }

        return ActionResult::ok(data: ['id' => $r->id], subject: $s, before: [], after: ['respon' => true, 'jawaban' => count($simpan)],
            message: 'Terima kasih, jawaban Anda tersimpan.');
    }
}
