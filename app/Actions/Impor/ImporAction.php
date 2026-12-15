<?php

namespace App\Actions\Impor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisImpor;
use App\Models\ImporBatch;
use App\Support\AksesUnit;
use App\Support\Impor\TemplateImpor;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Kerangka Pusat Impor Data (SPEC §6.1, D-029): satu Action per berkas (maks. 500 baris).
 *
 * - Setiap baris diperiksa (validasi + duplikat di berkas & di DB) → valid / dilewati / galat.
 * - Bila ada galat dan `simpan_sebagian` tidak dicentang, tidak ada yang disimpan.
 * - "Periksa dulu" = Action yang sama dengan dry_run (laporan sama, tanpa simpan).
 * - Satu entri audit per batch + baris `impor_batch`; laporan tidak memuat NIK/HP.
 */
abstract class ImporAction extends Action
{
    public const VALID = 'valid';

    public const DILEWATI = 'dilewati';

    public const GALAT = 'galat';

    abstract protected function jenis(): JenisImpor;

    /**
     * Izin data yang juga dibutuhkan selain `impor.run`.
     *
     * @return list<string>
     */
    abstract protected function izinData(): array;

    /**
     * Periksa semua baris. Setiap entri: baris, status, label, pesan, dan `data` (hanya untuk valid).
     *
     * @param  list<array<string, mixed>>  $baris
     * @return list<array{baris: int, status: string, label: string, pesan: list<string>, data?: array<string, mixed>}>
     */
    abstract protected function periksa(array $baris, int $unitId, Actor $actor): array;

    /**
     * Simpan baris valid; kembalikan id yang dibuat.
     *
     * @param  list<array<string, mixed>>  $data
     * @return list<int>
     */
    abstract protected function simpan(array $data, int $unitId, Actor $actor): array;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function permission(): string
    {
        return 'impor.run';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! AksesUnit::boleh($actor, self::id($input, 'unit_id'))) {
            return false;
        }

        foreach ($this->izinData() as $izin) {
            if (! $actor->can($izin)) {
                return false;
            }
        }

        return $this->bolehKolomRahasia($actor, is_array($input['baris'] ?? null) ? $input['baris'] : []);
    }

    /**
     * Kolom rahasia (NIK) di berkas hanya boleh diimpor pemegang izin terkait.
     *
     * @param  array<mixed>  $baris
     */
    protected function bolehKolomRahasia(Actor $actor, array $baris): bool
    {
        return true;
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'nama_berkas' => ['required', 'string', 'max:255'],
            'baris' => ['required', 'array', 'min:1', 'max:'.TemplateImpor::MAKS_BARIS],
            'baris.*' => ['array'],
            'simpan_sebagian' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = (int) $input['unit_id'];

        /** @var list<array<string, mixed>> $baris */
        $baris = array_values($input['baris']);
        $laporan = $this->periksa($baris, $unitId, $actor);

        $hitung = ['total' => count($laporan), self::VALID => 0, self::DILEWATI => 0, self::GALAT => 0];

        foreach ($laporan as $l) {
            $hitung[$l['status']]++;
        }

        $tampil = array_map(fn (array $l): array => [
            'baris' => $l['baris'],
            'status' => $l['status'],
            'label' => $l['label'],
            'pesan' => $l['pesan'],
        ], $laporan);

        if ($hitung[self::GALAT] > 0 && ! ($input['simpan_sebagian'] ?? false)) {
            return ActionResult::ok(
                data: ['ringkasan' => $hitung, 'disimpan' => 0, 'laporan' => $tampil],
                before: [],
                after: [],
                warnings: ["{$hitung[self::GALAT]} baris galat. Perbaiki berkas, atau centang \"Simpan baris yang valid saja\"."],
                message: 'Tidak ada data yang disimpan.',
            );
        }

        $valid = array_values(array_map(
            fn (array $l): array => $l['data'] ?? [],
            array_filter($laporan, fn (array $l): bool => $l['status'] === self::VALID),
        ));

        $ids = $valid === [] ? [] : $this->simpan($valid, $unitId, $actor);

        $batch = ImporBatch::query()->create([
            'jenis' => $this->jenis(),
            'nama_berkas' => mb_substr((string) $input['nama_berkas'], 0, 255),
            'unit_id' => $unitId,
            'jumlah_baris' => $hitung['total'],
            'jumlah_berhasil' => count($ids),
            'jumlah_dilewati' => $hitung[self::DILEWATI],
            'jumlah_galat' => $hitung[self::GALAT],
            'ringkasan' => array_values(array_filter($tampil, fn (array $l): bool => $l['status'] !== self::VALID)),
        ]);

        return ActionResult::ok(
            data: ['ringkasan' => $hitung, 'disimpan' => count($ids), 'batch_id' => $batch->id, 'laporan' => $tampil],
            subject: $batch,
            before: [],
            after: [
                'jenis' => $this->jenis()->value,
                'nama_berkas' => $batch->nama_berkas,
                'unit_id' => $unitId,
                'ringkasan' => $hitung,
                'id_dibuat' => $ids,
            ],
            message: count($ids)." data {$this->jenis()->getLabel()} disimpan, {$hitung[self::DILEWATI]} dilewati, {$hitung[self::GALAT]} galat.",
        );
    }

    /**
     * Validasi satu baris dengan judul kolom template sebagai nama atribut.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $rules
     * @return list<string>
     */
    protected function validasiBaris(array $data, array $rules): array
    {
        $nama = array_map(fn (array $k): string => $k['judul'], TemplateImpor::kolom($this->jenis()));
        $validator = Validator::make($data, $rules, [], $nama);

        return $validator->fails() ? array_values($validator->errors()->all()) : [];
    }

    /**
     * @param  list<string>  $pesan
     * @param  array<string, mixed>|null  $data
     * @return array{baris: int, status: string, label: string, pesan: list<string>, data?: array<string, mixed>}
     */
    protected static function entri(int $baris, string $status, string $label, array $pesan = [], ?array $data = null): array
    {
        $entri = ['baris' => $baris, 'status' => $status, 'label' => $label, 'pesan' => $pesan];

        if ($data !== null) {
            $entri['data'] = $data;
        }

        return $entri;
    }

    protected static function teks(mixed $nilai): ?string
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $nilai = trim((string) $nilai);

        return $nilai === '' ? null : $nilai;
    }

    /** "ya", "y", "1", "true" → true. */
    protected static function ya(mixed $nilai): bool
    {
        return in_array(mb_strtolower((string) self::teks($nilai)), ['ya', 'y', '1', 'true', 'iya'], true);
    }
}
