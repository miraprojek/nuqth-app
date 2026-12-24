<?php

namespace App\Actions\Kepegawaian;

use App\Agent\Actor;
use App\Enums\JenisKelamin;
use App\Enums\JenisPegawai;
use App\Enums\StatusKepegawaian;
use App\Models\Pegawai;
use App\Support\Nik;
use Closure;
use Illuminate\Validation\Rule;

/** Aturan data pegawai (ustadz & tendik), dipakai BuatPegawai, UbahPegawai, dan ImporPegawai. */
trait AturanPegawai
{
    /** Kolom rahasia: hanya pemegang `pegawai.lihat_rekening` yang boleh menulis/melihat utuh. */
    protected const KOLOM_RAHASIA_PEGAWAI = ['nik', 'rekening'];

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalkanPegawai(array $input): array
    {
        if (array_key_exists('nik', $input)) {
            $input['nik'] = Nik::normalkan($input['nik']);
        }

        if (isset($input['rekening']) && is_array($input['rekening'])) {
            $rek = array_map(fn (mixed $v): mixed => is_string($v) ? trim($v) : $v, $input['rekening']);

            if (isset($rek['nomor']) && is_string($rek['nomor'])) {
                $rek['nomor'] = preg_replace('/[\s.\-]/', '', $rek['nomor']);
            }

            $input['rekening'] = array_filter($rek, fn (mixed $v): bool => $v !== null && $v !== '') === [] ? null : $rek;
        }

        foreach (['niy', 'nuptk'] as $key) {
            if (isset($input[$key]) && is_scalar($input[$key])) {
                $nilai = trim((string) $input[$key]);
                $input[$key] = $nilai === '' ? null : $nilai;
            }
        }

        return $input;
    }

    /** @param array<string, mixed> $input */
    protected function bolehKolomRahasiaPegawai(Actor $actor, array $input): bool
    {
        foreach (self::KOLOM_RAHASIA_PEGAWAI as $key) {
            if (array_key_exists($key, $input) && ! $actor->can('pegawai.lihat_rekening')) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed> */
    protected function aturanPegawai(?int $abaikanId, bool $cekUnikDb = true): array
    {
        $niy = ['nullable', 'string', 'max:30'];
        $nuptk = ['nullable', 'digits:16'];
        $nik = ['nullable', 'regex:'.Nik::POLA];

        if ($cekUnikDb) {
            $niy[] = Rule::unique('pegawai', 'niy')->ignore($abaikanId);
            $nuptk[] = Rule::unique('pegawai', 'nuptk')->ignore($abaikanId);
            $nik[] = $this->nikPegawaiUnik($abaikanId);
        }

        return [
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'niy' => $niy,
            'nuptk' => $nuptk,
            'jenis' => ['required', Rule::enum(JenisPegawai::class)],
            'status_kepegawaian' => ['required', Rule::enum(StatusKepegawaian::class)],
            'tmt' => ['nullable', 'date'],
            'jk' => ['nullable', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before:today'],
            'pendidikan_terakhir' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'asal_daerah' => ['nullable', 'string', 'max:100'],
            'nik' => $nik,
            'rekening' => ['nullable', 'array:bank,nomor,atas_nama'],
            'rekening.bank' => ['required_with:rekening', 'string', 'max:50'],
            'rekening.nomor' => ['required_with:rekening', 'regex:/^\d{5,20}$/'],
            'rekening.atas_nama' => ['required_with:rekening', 'string', 'max:150'],
            'foto' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function nikPegawaiUnik(?int $abaikanId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($abaikanId): void {
            $ada = Pegawai::query()->withoutGlobalScopes()
                ->where('nik_hash', Nik::hash(is_string($value) ? $value : null))
                ->when($abaikanId !== null, fn ($q) => $q->whereKeyNot($abaikanId))
                ->exists();

            if ($ada) {
                $fail('NIK sudah terdaftar pada pegawai lain.');
            }
        };
    }

    /**
     * NIK/rekening di audit hanya ditandai berubah, tidak pernah dicatat isinya.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, bool>  $adaLama
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected static function samarkanAuditPegawai(array $before, array $after, array $adaLama, Pegawai $pegawai): array
    {
        unset($before['nik_hash'], $after['nik_hash']);

        foreach (self::KOLOM_RAHASIA_PEGAWAI as $key) {
            if (array_key_exists($key, $after)) {
                $before[$key] = ($adaLama[$key] ?? false) ? 'diisi' : null;
                $after[$key] = $pegawai->getAttribute($key) === null ? null : 'diisi (baru)';
            }
        }

        return [$before, $after];
    }
}
