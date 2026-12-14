<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\BahasaPengantar;
use App\Enums\TemplateRapor;
use App\Models\PengaturanRapor;
use Illuminate\Validation\Rule;

/** Template rapor per unit (nasional/diniyah Arab), bahasa, tabel predikat, dan judul (SPEC §6.3). R2. */
final class AturPengaturanRapor extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur pengaturan rapor';
    }

    public function permission(): string
    {
        return 'komponen_nilai.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'template' => ['required', Rule::enum(TemplateRapor::class)],
            'bahasa' => ['required', Rule::enum(BahasaPengantar::class)],
            'predikat' => ['required', 'array', 'min:2', 'max:10'],
            'predikat.*.min' => ['required', 'numeric', 'min:0', 'max:100', 'distinct'],
            'predikat.*.kode' => ['required', 'string', 'max:5', 'distinct'],
            'predikat.*.label' => ['required', 'string', 'max:40'],
            'predikat.*.label_arab' => ['nullable', 'string', 'max:40'],
            'judul' => ['nullable', 'string', 'max:120'],
            'judul_arab' => ['nullable', 'string', 'max:120'],
            'jabatan_kepala' => ['nullable', 'string', 'max:60'],
            'tanggal_rapor' => ['nullable', 'date'],
            'angka_arab' => ['sometimes', 'boolean'],
            'tampilkan_peringkat' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $predikat = array_values(array_map(fn (array $p): array => [
            'min' => (float) $p['min'] == (int) $p['min'] ? (int) $p['min'] : (float) $p['min'],
            'kode' => (string) $p['kode'],
            'label' => (string) $p['label'],
            'label_arab' => isset($p['label_arab']) && $p['label_arab'] !== '' ? (string) $p['label_arab'] : null,
        ], $input['predikat']));
        usort($predikat, fn (array $a, array $b): int => $b['min'] <=> $a['min']);
        $input['predikat'] = $predikat;

        $pengaturan = PengaturanRapor::query()->withoutGlobalScopes()->firstOrNew(['unit_id' => (int) $input['unit_id']]);
        $baru = ! $pengaturan->exists;
        [$before, $after] = $this->ubahModel($pengaturan, $input);

        if ($after === [] && ! $baru) {
            return ActionResult::ok(data: ['id' => $pengaturan->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        return ActionResult::ok(
            data: ['id' => $pengaturan->id],
            subject: $pengaturan,
            before: $baru ? [] : $before,
            after: $after,
            message: 'Pengaturan rapor disimpan.',
        );
    }
}
