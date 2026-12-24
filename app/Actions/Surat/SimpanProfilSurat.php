<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Models\Pegawai;
use App\Models\SuratKeluar;
use App\Models\SuratProfil;
use App\Models\Unit;
use App\Support\AksesUnit;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Surat\LogoSurat;
use App\Support\Surat\PenomoranSurat;
use App\Support\Surat\ProfilSurat;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan kop, logo, kode, pola nomor, dan penandatangan satu penerbit (D-224). Hanya surat berikutnya yang berubah; surat sah memakai isi bekunya. R2.
 *
 * Input: unit_id? (kosong = pondok), kode_surat_lembaga, lembaga, yayasan?, subjudul?, identitas_izin?, alamat?, telepon?, surel?, laman?, kota?, logo_path? (unggahan
 *        PNG/JPG di `surat-logo`, null = hapus, tidak dikirim = tetap), pakai_logo_yayasan?, penandatangan_pegawai_id?, penandatangan_nama?, penandatangan_jabatan?, penandatangan_nomor?, pola_nomor?, kode_jenis?
 */
final class SimpanProfilSurat extends Action
{
    use MengubahModel;

    private const KOLOM = ['kode_surat_lembaga', 'yayasan', 'lembaga', 'subjudul', 'identitas_izin', 'alamat', 'telepon', 'surel', 'laman', 'kota',
        'pakai_logo_yayasan', 'penandatangan_pegawai_id', 'penandatangan_nama', 'penandatangan_jabatan', 'penandatangan_nomor'];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan kop dan nomor surat';
    }

    public function permission(): string
    {
        return 'surat_resmi.profil';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesUnit::boleh($actor, self::id($input, 'unit_id'));
    }

    public function prepare(array $input): array
    {
        if (is_string($input['kode_surat_lembaga'] ?? null)) {
            $input['kode_surat_lembaga'] = strtoupper(trim($input['kode_surat_lembaga']));
        }

        if (is_array($input['kode_jenis'] ?? null)) {
            $input['kode_jenis'] = array_map(fn (mixed $k): mixed => is_string($k) ? strtoupper(trim($k)) : $k, $input['kode_jenis']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $kode = ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9.\-]*$/'];

        return [
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'kode_surat_lembaga' => $kode,
            'yayasan' => ['nullable', 'string', 'max:150'],
            'lembaga' => ['required', 'string', 'max:150'],
            'subjudul' => ['nullable', 'string', 'max:150'],
            'identitas_izin' => ['nullable', 'string', 'max:200'],
            'alamat' => ['nullable', 'string', 'max:300'],
            'telepon' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() \-]*$/'],
            'surel' => ['nullable', 'email', 'max:150'],
            'laman' => ['nullable', 'string', 'max:150'],
            'kota' => ['nullable', 'string', 'max:100'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'pakai_logo_yayasan' => ['nullable', 'boolean'],
            'penandatangan_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'penandatangan_nama' => ['nullable', 'string', 'max:150'],
            'penandatangan_jabatan' => ['nullable', 'string', 'max:150'],
            'penandatangan_nomor' => ['nullable', 'string', 'max:50', 'regex:/^(?!\d{16}$).*/'], // 16 angka = NIK
            'pola_nomor' => ['nullable', 'string', 'max:80', function (string $atribut, mixed $nilai, Closure $fail): void {
                if (($galat = PenomoranSurat::galatPola((string) $nilai)) !== null) {
                    $fail($galat);
                }
            }],
            'kode_jenis' => ['nullable', 'array:'.implode(',', array_column(JenisSurat::resmi(), 'value'))],
            'kode_jenis.*' => [...$kode, 'distinct'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unitId = self::id($input, 'unit_id');
        $kunci = ProfilSurat::kunci($unitId);
        // Semua profil dikunci supaya dua penerbit tidak bisa memilih kode yang sama bersamaan.
        SuratProfil::query()->withoutGlobalScope('unit')->lockForUpdate()->get(['id']);
        $lama = ProfilSurat::untuk($unitId);
        $kodeJenis = [...$lama['kode_jenis'], ...($input['kode_jenis'] ?? [])];
        $this->pastikanKode($kunci, $input['kode_surat_lembaga'], $kodeJenis);

        $pegawaiId = self::id($input, 'penandatangan_pegawai_id');

        if ($pegawaiId !== null && ! Pegawai::query()->whereKey($pegawaiId)->exists()) {
            throw ValidationException::withMessages(['penandatangan_pegawai_id' => 'Pegawai ini di luar cakupan unit Anda.']);
        }

        $data = array_intersect_key($input, array_flip(self::KOLOM));

        if ($pegawaiId !== null) {
            $data = [...$data, 'penandatangan_nama' => null, 'penandatangan_nomor' => null];
        }

        if (array_key_exists('logo_path', $input)) {
            $data['logo'] = $input['logo_path'] === null ? null : LogoSurat::simpan('local', BerkasPrivat::periksa($input['logo_path'], LogoSurat::FOLDER, ['image/png', 'image/jpeg'], 1024, 'logo_path')['path']);
        }

        $m = SuratProfil::query()->withoutGlobalScope('unit')->where('kunci', $kunci)->first() ?? new SuratProfil(['kunci' => $kunci, 'unit_id' => $unitId]);
        [$before, $after] = $this->ubahModel($m, [...$data, 'pola_nomor' => $input['pola_nomor'] ?? $lama['pola'], 'kode_jenis' => $kodeJenis]);

        return ActionResult::ok(data: ['id' => $m->id], subject: $m, before: $m->wasRecentlyCreated ? [] : $before, after: $after, message: "Kop dan nomor surat {$m->lembaga} disimpan. Surat yang sudah sah tidak berubah.");
    }

    /**
     * Kode lembaga tidak boleh milik penerbit lain, termasuk kode bawaan dan kode yang sudah tercetak di suratnya.
     *
     * @param  array<string, string>  $kodeJenis
     */
    private function pastikanKode(string $kunci, string $kode, array $kodeJenis): void
    {
        $profil = SuratProfil::query()->withoutGlobalScope('unit')->pluck('kode_surat_lembaga', 'kunci');
        $berlaku = Unit::query()->withoutGlobalScopes()->whereNull('deleted_at')->get()
            ->mapWithKeys(fn (Unit $u): array => [ProfilSurat::kunci($u->id) => ProfilSurat::kodeBawaan($u)])->put('pondok', ProfilSurat::KODE_PONDOK)->merge($profil);
        $terpakai = SuratKeluar::query()->withoutGlobalScopes()->whereNotIn('kunci_penerbit', ['umum', $kunci])->where('data->kop->kode', $kode)->exists();

        if ($terpakai || $berlaku->except($kunci)->contains(fn (string $k): bool => strcasecmp($k, $kode) === 0)) {
            throw ValidationException::withMessages(['kode_surat_lembaga' => "Kode {$kode} sudah dipakai penerbit lain."]);
        }

        if (count(array_unique($kodeJenis)) !== count($kodeJenis)) {
            throw ValidationException::withMessages(['kode_jenis' => 'Setiap jenis surat harus punya kode yang berbeda.']);
        }

        foreach ($kodeJenis as $jenis => $k) {
            if (SuratKeluar::query()->withoutGlobalScopes()->where('kunci_penerbit', $kunci)->where('kode', $k)->where('jenis_surat', '!=', $jenis)->whereNotNull('nomor')->exists()) {
                throw ValidationException::withMessages(["kode_jenis.{$jenis}" => "Kode {$k} sudah tercetak di surat jenis lain."]);
            }
        }
    }
}
