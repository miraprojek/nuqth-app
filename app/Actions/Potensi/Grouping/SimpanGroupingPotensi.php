<?php

namespace App\Actions\Potensi\Grouping;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeGrouping;
use App\Models\PotensiGrouping;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PembagiKelompok;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Simpan pembagian kelompok ke riwayat. Tanpa `kelompok`, dibagi otomatis; dengan `kelompok`, susunan hasil suntingan diperiksa dan skornya dihitung ulang. R1. */
final class SimpanGroupingPotensi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan kelompok belajar';
    }

    public function permission(): string
    {
        return 'potensi.grouping';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPotensi::bolehKelas($actor, self::id($input, 'sesi_id'), self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'grouping_id' => ['nullable', 'integer', Rule::exists('potensi_grouping', 'id')->where('sesi_id', $input['sesi_id'] ?? 0)->where('kelas_id', $input['kelas_id'] ?? 0)->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:150'],
            'metode' => ['required', Rule::enum(MetodeGrouping::class)],
            'jumlah' => ['nullable', 'integer', 'between:1,40', Rule::requiredIf(($input['metode'] ?? '') === MetodeGrouping::Heterogen->value)],
            'kapasitas' => ['nullable', 'integer', 'between:1,60'],
            'seed' => ['required', 'integer', 'between:0,4294967295'],
            'kelompok' => ['sometimes', 'array', 'min:1', 'max:41'],
            'kelompok.*.nama' => ['required', 'string', 'max:80'],
            'kelompok.*.kode' => ['nullable', 'string', 'max:10'],
            'kelompok.*.anggota' => ['present', 'array'],
            'kelompok.*.anggota.*' => ['integer', 'distinct'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->findOrFail($input['sesi_id']);
        $metode = MetodeGrouping::from($input['metode']);
        $siswa = PembagiKelompok::siswa($sesi, (int) $input['kelas_id']);

        if ($siswa === []) {
            throw ValidationException::withMessages(['kelas_id' => 'Belum ada hasil KM di kelas ini.']);
        }

        $hasil = isset($input['kelompok'])
            ? PembagiKelompok::periksaSuntingan($sesi, $siswa, $metode, $input['kelompok'])
            : PembagiKelompok::bagi($sesi, $siswa, $metode, $input['jumlah'] ?? null, $input['kapasitas'] ?? null, (int) $input['seed']);

        $grouping = isset($input['grouping_id']) ? PotensiGrouping::query()->withoutGlobalScope('unit')->findOrFail($input['grouping_id']) : new PotensiGrouping;
        $before = $grouping->exists ? ['nama' => $grouping->nama, 'jml_kelompok' => $grouping->jml_kelompok] : [];
        $grouping->fill([
            'unit_id' => $sesi->unit_id, 'sesi_id' => $sesi->id, 'kelas_id' => (int) $input['kelas_id'], 'jenis_analisis' => 'KM', 'nama' => $input['nama'], 'metode' => $metode,
            'jml_kelompok' => count($hasil['kelompok']), 'parameter' => ['jumlah' => $input['jumlah'] ?? null, 'kapasitas' => $input['kapasitas'] ?? null, 'seed' => (int) $input['seed'], 'disunting' => isset($input['kelompok'])], 'hasil' => $hasil,
        ])->save();

        return ActionResult::ok(data: ['grouping_id' => $grouping->id, 'hasil' => $hasil], subject: $grouping, before: $before, after: ['nama' => $grouping->nama, 'jml_kelompok' => $grouping->jml_kelompok, 'metode' => $metode->value], message: 'Kelompok tersimpan di riwayat.');
    }
}
