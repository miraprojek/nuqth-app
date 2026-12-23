<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\CakupanJabatan;
use App\Enums\StatusMasaKhidmat;
use App\Enums\StatusPenugasan;
use App\Models\Divisi;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Master jabatan: divisi, atasan, formasi, dan tupoksi (SPEC §6.9, D-219). Pejabatnya diatur lewat `App\Actions\Organisasi\TugaskanPengurus`.
 * Unit jabatan tidak berubah setelah dibuat. R1.
 */
final class SimpanStrukturOrganisasi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan jabatan dan tupoksi';
    }

    public function permission(): string
    {
        return 'organisasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'struktur_organisasi_id');

        return parent::authorize($actor, $input)
            && ($id === null ? AksesUnit::boleh($actor, self::id($input, 'unit_id')) : $this->bolehUnitTarget($actor, StrukturOrganisasi::class, $id));
    }

    public function rules(array $input): array
    {
        return [
            'struktur_organisasi_id' => ['nullable', 'integer', Rule::exists('struktur_organisasi', 'id')->whereNull('deleted_at')],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'divisi_id' => ['nullable', 'integer', Rule::exists('divisi', 'id')->whereNull('deleted_at')],
            'jabatan' => ['required', 'string', 'max:150'],
            'cakupan' => ['nullable', Rule::enum(CakupanJabatan::class)],
            'formasi' => ['nullable', 'integer', 'min:1', 'max:99'],
            'atasan_id' => ['nullable', 'integer', Rule::exists('struktur_organisasi', 'id')->whereNull('deleted_at')],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:999'],
            'tupoksi' => ['nullable', 'array:tugas_pokok,'.implode(',', array_keys(StrukturOrganisasi::DAFTAR_TUPOKSI))],
            'tupoksi.tugas_pokok' => ['nullable', 'string', 'max:2000'],
            ...collect(StrukturOrganisasi::DAFTAR_TUPOKSI)->keys()->flatMap(fn (string $k): array => [
                "tupoksi.{$k}" => ['nullable', 'array', 'max:30'], "tupoksi.{$k}.*" => ['required', 'string', 'max:500'],
            ])->all(),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'struktur_organisasi_id');
        $s = $id === null ? new StrukturOrganisasi(['unit_id' => self::id($input, 'unit_id')]) : StrukturOrganisasi::query()->lockForUpdate()->findOrFail($id);
        $data = array_intersect_key($input, array_flip(['divisi_id', 'jabatan', 'cakupan', 'formasi', 'atasan_id', 'urutan', 'tupoksi']));
        $data = array_filter($data, fn (mixed $v, string $k): bool => $v !== null || in_array($k, ['divisi_id', 'atasan_id', 'tupoksi'], true), ARRAY_FILTER_USE_BOTH);

        $tolak = $this->periksa($s, self::id($input, 'divisi_id'), self::id($input, 'atasan_id'), (int) ($data['formasi'] ?? $s->formasi ?? 1));

        if ($tolak !== null) {
            return ActionResult::rejected($tolak);
        }

        [$before, $after] = $this->ubahModel($s, $data);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $id === null ? [] : $before, after: $after, message: "Jabatan {$s->jabatan} disimpan.");
    }

    private function periksa(StrukturOrganisasi $s, ?int $divisiId, ?int $atasanId, int $formasi): ?string
    {
        if ($divisiId !== null && Divisi::query()->withoutGlobalScope('unit')->whereKey($divisiId)->value('unit_id') !== $s->unit_id) {
            return 'Divisi harus dari unit yang sama dengan jabatan.';
        }

        // Naik lewat rantai atasan: jabatan ini tidak boleh ditemukan di atas dirinya sendiri.
        $dilalui = [];

        for ($atas = $atasanId; $atas !== null && ! isset($dilalui[$atas]); $atas = $a->atasan_id) {
            if ($atas === $s->id) {
                return 'Atasan melingkar: jabatan itu berada di bawah jabatan ini.';
            }

            $dilalui[$atas] = true;
            $a = StrukturOrganisasi::query()->withoutGlobalScope('unit')->withTrashed()->findOrFail($atas);

            if ($atas === $atasanId && $a->unit_id !== null && $a->unit_id !== $s->unit_id) {
                return 'Atasan harus dari unit yang sama atau dari tingkat pondok.';
            }
        }

        $terisi = $s->exists ? (int) PenugasanPengurus::query()->where('struktur_organisasi_id', $s->id)->where('status', StatusPenugasan::Aktif->value)
            ->whereIn('masa_khidmat_id', MasaKhidmat::query()->where('status', '!=', StatusMasaKhidmat::Selesai->value)->select('id'))
            ->groupBy('masa_khidmat_id')->selectRaw('count(*) as n')->pluck('n')->max() : 0;

        return $formasi < $terisi ? "Formasi tidak boleh kurang dari {$terisi} orang yang sedang menjabat." : null;
    }
}
