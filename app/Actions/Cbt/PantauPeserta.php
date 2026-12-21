<?php

namespace App\Actions\Cbt;

use App\Agent\Actor;
use App\Models\UjianPeserta;
use App\Support\Cbt\AksesPantau;
use Illuminate\Validation\Rule;

/** Lingkup Action pengawas CBT: semua peserta yang dipilih harus berada di ruang/jadwal yang boleh dipantau pelaku. */
trait PantauPeserta
{
    /** @param  array<string, mixed>  $input */
    protected function bolehPantau(Actor $actor, array $input): bool
    {
        $ids = array_filter((array) ($input['peserta_ids'] ?? []), is_numeric(...));
        $peserta = UjianPeserta::query()->with('ujian')->whereIn('id', $ids)->get();
        $ruang = [];

        foreach ($peserta as $p) {
            $ruang[$p->ujian_id] ??= [AksesPantau::ruang($actor, $p->ujian)];

            if ($ruang[$p->ujian_id][0] !== null && ! in_array($p->ruang_id, $ruang[$p->ujian_id][0], true)) {
                return false;
            }
        }

        return AksesPantau::berizin($actor) || $actor->isSystem();
    }

    /** @return array<string, mixed> */
    protected static function aturanPeserta(): array
    {
        return [
            'peserta_ids' => ['required', 'array', 'min:1', 'max:500'],
            // Hanya sesi mesin baru; ujian lama tetap memakai Action pengawasnya sendiri.
            'peserta_ids.*' => ['integer', 'distinct', Rule::exists('ujian_peserta', 'id')->where(fn ($q) => $q->whereIn('ujian_id', fn ($s) => $s->select('id')->from('ujian')->whereNotNull('bank_soal_id')->whereNull('deleted_at')))],
        ];
    }
}
