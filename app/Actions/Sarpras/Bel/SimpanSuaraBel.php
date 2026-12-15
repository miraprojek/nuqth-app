<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BelSuara;
use Illuminate\Validation\Rule;

/** Tambah suara bel: berkas audio (mp3/ogg, disimpan pemanggil di disk publik) atau teks TTS yang dibacakan peramban layar. R1. */
final class SimpanSuaraBel extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan suara bel';
    }

    public function permission(): string
    {
        return 'bel.kelola';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function rules(array $input): array
    {
        $jenis = $input['jenis'] ?? null;

        return [
            'bel_suara_id' => ['nullable', 'integer', 'exists:bel_suara,id'],
            'nama' => ['required', 'string', 'max:100'],
            'jenis' => ['required', Rule::in(['audio', 'tts'])],
            'berkas' => [Rule::requiredIf($jenis === 'audio' && ! isset($input['bel_suara_id'])), 'nullable', 'string', 'max:255'],
            'teks_tts' => [Rule::requiredIf($jenis === 'tts'), 'nullable', 'string', 'max:500'],
            'durasi_detik' => ['nullable', 'integer', 'between:1,600'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['nama', 'jenis', 'berkas', 'teks_tts', 'durasi_detik']));
        $s = isset($input['bel_suara_id']) ? BelSuara::query()->findOrFail((int) $input['bel_suara_id']) : new BelSuara;
        $sebelum = $s->exists ? $s->only(['nama', 'jenis', 'berkas', 'teks_tts']) : [];

        if ($s->exists && blank($data['berkas'] ?? null)) {
            unset($data['berkas']);
        }

        $s->fill($data)->save();

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $sebelum, after: $s->only(['nama', 'jenis', 'berkas', 'teks_tts']), message: 'Suara bel disimpan.');
    }
}
