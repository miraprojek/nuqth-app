<?php

namespace App\Actions\Lisan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianLisanTemplate;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Template penilaian lisan (Tahap 12C-2, D-157): aspek (kode, nama, nama Arab), skala min–maks (bawaan 3–8), predikat
 * pada skala 0–10, dan bahasa blangko. Pos menyalin template saat disimpan, jadi mengubah template tidak mengubah
 * nilai lama. Template tanpa unit (semua unit) hanya oleh pemegang akses semua unit. R1.
 *
 * Input: id?, unit_id?, nama, bahasa (ar|en|id), skala_min, skala_maks, aspek[] {kode, nama, nama_arab?}, predikat[] {min, nama, nama_arab?}, is_aktif?.
 */
final class SimpanTemplateLisan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan template ujian lisan';
    }

    public function permission(): string
    {
        return 'ujian_lisan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unit = $input['unit_id'] ?? UjianLisanTemplate::query()->find((int) ($input['id'] ?? 0))?->unit_id;

        return parent::authorize($actor, $input)
            && ($unit === null ? $actor->isSystem() || $actor->can('unit.akses_semua') : AksesUnit::boleh($actor, (int) $unit));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', Rule::exists('ujian_lisan_template', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'nama' => ['required', 'string', 'max:120'],
            'bahasa' => ['required', Rule::in(['ar', 'en', 'id'])],
            'skala_min' => ['required', 'integer', 'min:0', 'max:9'],
            'skala_maks' => ['required', 'integer', 'gt:skala_min', 'max:10'],
            'aspek' => ['required', 'array', 'min:1', 'max:10'],
            'aspek.*.kode' => ['required', 'string', 'max:20', 'alpha_dash', 'distinct'],
            'aspek.*.nama' => ['required', 'string', 'max:80'],
            'aspek.*.nama_arab' => ['nullable', 'string', 'max:80'],
            'predikat' => ['nullable', 'array', 'max:8'],
            'predikat.*.min' => ['required', 'numeric', 'min:0', 'max:10', 'distinct'],
            'predikat.*.nama' => ['required', 'string', 'max:40'],
            'predikat.*.nama_arab' => ['nullable', 'string', 'max:40'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = isset($input['id']) ? UjianLisanTemplate::query()->findOrFail($input['id']) : new UjianLisanTemplate;
        $before = $t->exists ? $t->only(['nama', 'skala_min', 'skala_maks', 'aspek', 'predikat']) : [];
        $predikat = collect((array) ($input['predikat'] ?? []))->map(fn (array $p): array => ['min' => (float) $p['min'], 'nama' => $p['nama'], 'nama_arab' => $p['nama_arab'] ?? null])
            ->sortByDesc('min')->values()->all();

        if ($t->exists && $t->unit_id !== ($input['unit_id'] ?? null) && array_key_exists('unit_id', $input)) {
            throw ValidationException::withMessages(['unit_id' => 'Unit template tidak bisa dipindah.']);
        }

        $t->fill([
            'unit_id' => $t->exists ? $t->unit_id : ($input['unit_id'] ?? null),
            'nama' => $input['nama'], 'bahasa' => $input['bahasa'], 'skala_min' => (int) $input['skala_min'], 'skala_maks' => (int) $input['skala_maks'],
            'aspek' => array_map(fn (array $a): array => ['kode' => $a['kode'], 'nama' => $a['nama'], 'nama_arab' => $a['nama_arab'] ?? null], array_values($input['aspek'])),
            'predikat' => $predikat, 'is_aktif' => (bool) ($input['is_aktif'] ?? true),
        ])->save();

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: $before, after: $t->only(['nama', 'skala_min', 'skala_maks', 'aspek', 'predikat']),
            message: "Template {$t->nama} tersimpan.");
    }
}
