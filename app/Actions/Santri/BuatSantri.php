<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Santri;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Menambah santri (SPEC §6.1 Data Santri), opsional langsung ditempatkan di kelas. R2.
 * NIK & catatan kesehatan hanya boleh diisi pemegang `santri.lihat_nik` dan tidak pernah dicatat utuh.
 */
final class BuatSantri extends Action
{
    use AturanSantri, CakupanUnit, MenempatkanKelas, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tambah '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'santri.create';
    }

    public function prepare(array $input): array
    {
        return $this->normalkanSantri($input);
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null])
            && $this->bolehKolomRahasia($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            ...$this->aturanSantri(self::id($input, 'unit_id'), null),
            'kelas_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = isset($input['kelas_id']) ? $this->kelasUntukSantriBaru((int) $input['kelas_id'], (int) $input['unit_id'], 1) : null;

        $santri = Santri::query()->create([
            ...Arr::except($input, 'kelas_id'),
            'status' => StatusSantri::Aktif,
            'tanggal_masuk' => $input['tanggal_masuk'] ?? now()->toDateString(),
        ]);

        if ($kelas !== null) {
            $this->masukkanKeKelas($santri, $kelas, $santri->tanggal_masuk?->toDateString() ?? now()->toDateString());
        }

        return ActionResult::ok(
            data: ['id' => $santri->id, 'nis' => $santri->nis],
            subject: $santri,
            before: [],
            after: [
                ...$this->nilaiModel($santri, [...Santri::KOLOM, 'kelas_id']),
                ...self::auditRahasia(Arr::only($input, self::kolomRahasiaSantri())),
            ],
            message: istilah('santri')." {$santri->nama} ditambahkan.",
        );
    }
}
