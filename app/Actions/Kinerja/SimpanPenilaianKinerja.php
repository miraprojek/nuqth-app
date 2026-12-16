<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Kinerja\SkorKinerja;
use App\Models\Pegawai;
use App\Models\PenilaianKinerja;
use Illuminate\Validation\Rule;

/** Penilaian Kinerja Guru/Kepala Sekolah (PKG/PKKS, feature flag `pkg`): skor kompetensi 1–4 → nilai & predikat. R1. */
final class SimpanPenilaianKinerja extends Action
{
    use CakupanUnit, MengubahModel;

    public const KOMPETENSI_PKG = ['Pedagogik', 'Kepribadian', 'Sosial', 'Profesional'];

    public const KOMPETENSI_PKKS = ['Kepribadian', 'Manajerial', 'Kewirausahaan', 'Supervisi', 'Sosial'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan penilaian kinerja';
    }

    public function permission(): string
    {
        return 'kinerja.pkg';
    }

    public function feature(): string
    {
        return 'pkg';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'));
    }

    public function rules(array $input): array
    {
        return [
            'penilaian_kinerja_id' => ['nullable', 'integer', 'exists:penilaian_kinerja,id'],
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', 'in:pkg,pkks'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'kompetensi' => ['required', 'array', 'min:1', 'max:30'],
            'kompetensi.*' => ['required', 'integer', 'min:'.SkorKinerja::SKOR_MIN, 'max:'.SkorKinerja::SKOR_MAKS],
            'catatan' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kompetensi = array_map('intval', (array) $input['kompetensi']);
        $nilai = SkorKinerja::rataKompetensi($kompetensi);
        $data = ['pegawai_id' => (int) $input['pegawai_id'], 'jenis' => $input['jenis'], 'tahun' => (int) $input['tahun'], 'kompetensi' => $kompetensi,
            'nilai' => $nilai, 'predikat' => SkorKinerja::predikat($nilai), 'catatan' => $input['catatan'] ?? null, 'penilai_id' => $actor->userId];

        if (isset($input['penilaian_kinerja_id'])) {
            $p = PenilaianKinerja::query()->findOrFail((int) $input['penilaian_kinerja_id']);
            [$before, $after] = $this->ubahModel($p, $data);

            return ActionResult::ok(data: ['id' => $p->id, 'nilai' => $nilai], subject: $p, before: $before, after: $after, message: 'Penilaian kinerja diperbarui: '.$data['predikat'].'.');
        }

        $p = PenilaianKinerja::query()->create($data);

        return ActionResult::ok(data: ['id' => $p->id, 'nilai' => $nilai], subject: $p, before: [], after: ['nilai' => $nilai, 'predikat' => $data['predikat']],
            message: strtoupper($input['jenis']).' tersimpan: '.number_format($nilai, 1, ',', '.').' ('.$data['predikat'].').');
    }
}
