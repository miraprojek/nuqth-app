<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HubunganWali;
use App\Enums\JenisKelamin;
use App\Enums\StatusPendaftar;
use App\Models\SpmbGelombang;
use App\Models\SpmbJalur;
use App\Models\SpmbPendaftar;
use App\Support\Keuangan\Penomoran;
use App\Support\Nik;
use App\Support\Telepon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran SPMB dari formulir publik (Actor::publik; CAPTCHA + honeypot + throttle diperiksa controller). R1.
 * Gelombang harus terbuka dan jalur termasuk gelombang itu; berkas wajib jalur harus lengkap; NIK yang sama tidak boleh
 * mendaftar dua kali di gelombang yang sama. NIK disimpan terenkripsi, hasil & audit tidak pernah memuat NIK.
 *
 * Input: spmb_gelombang_id, spmb_jalur_id, tipe_asrama, nama, jk, tempat_lahir?, tanggal_lahir, nisn?, nik?, asal_sekolah?,
 *        alamat?, wali_nama, wali_hubungan, wali_phone, wali_email?, catatan_pendaftar?, setuju (accepted),
 *        berkas{jenis: path di spmb/masuk/}, nama_berkas{jenis: nama asli}?, ip_hash?.
 */
final class DaftarSpmb extends AksiSpmb
{
    use BerkasSpmb;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Daftar SPMB';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return true; // formulir publik
    }

    public function prepare(array $input): array
    {
        $input['wali_phone'] = Telepon::untukValidasi($input['wali_phone'] ?? null);
        $input['nik'] = Nik::normalkan($input['nik'] ?? null);
        foreach (['nama', 'wali_nama', 'tempat_lahir', 'asal_sekolah', 'nisn'] as $k) {
            if (isset($input[$k]) && is_string($input[$k])) {
                $input[$k] = trim(preg_replace('/\s+/', ' ', $input[$k]) ?? '') ?: null;
            }
        }
        if (isset($input['wali_email']) && is_string($input['wali_email'])) {
            $input['wali_email'] = mb_strtolower(trim($input['wali_email'])) ?: null;
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'spmb_gelombang_id' => ['required', 'integer', Rule::exists('spmb_gelombang', 'id')->whereNull('deleted_at')],
            'spmb_jalur_id' => ['required', 'integer', Rule::exists('spmb_jalur', 'id')->whereNull('deleted_at')],
            'tipe_asrama' => ['required', Rule::in(array_keys(SpmbPendaftar::TIPE_ASRAMA))],
            'nama' => ['required', 'string', 'min:3', 'max:150'],
            'jk' => ['required', Rule::enum(JenisKelamin::class)],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date', 'before:today', 'after:'.now()->subYears(30)->toDateString()],
            'nisn' => ['nullable', 'digits:10'],
            'nik' => ['nullable', 'regex:'.Nik::POLA],
            'asal_sekolah' => ['nullable', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'wali_nama' => ['required', 'string', 'min:3', 'max:150'],
            'wali_hubungan' => ['required', Rule::enum(HubunganWali::class)],
            'wali_phone' => ['required', 'string', 'regex:'.Telepon::POLA],
            'wali_email' => ['nullable', 'email', 'max:150'],
            'catatan_pendaftar' => ['nullable', 'string', 'max:1000'],
            'setuju' => ['accepted'],
            'berkas' => ['nullable', 'array'],
            'berkas.*' => ['string', $this->aturanBerkasMasuk()],
            'nama_berkas' => ['nullable', 'array'],
            'nama_berkas.*' => ['nullable', 'string', 'max:191'],
            'ip_hash' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $g = SpmbGelombang::query()->with('jalur')->findOrFail((int) $input['spmb_gelombang_id']);
        $jalur = $g->jalur->firstWhere('id', (int) $input['spmb_jalur_id']);

        if (! $g->isTerbuka()) {
            throw ValidationException::withMessages(['spmb_gelombang_id' => "Pendaftaran {$g->nama} sedang tidak dibuka."]);
        }

        if (! $jalur instanceof SpmbJalur || ! $jalur->is_aktif) {
            throw ValidationException::withMessages(['spmb_jalur_id' => 'Jalur tidak tersedia pada gelombang ini.']);
        }

        $berkas = array_filter((array) ($input['berkas'] ?? []));
        $kurang = array_diff_key($jalur->dokumen(), $berkas);
        if ($kurang !== []) {
            throw ValidationException::withMessages(['berkas' => 'Berkas wajib belum lengkap: '.implode(', ', $kurang).'.']);
        }
        $berkas = array_intersect_key($berkas, SpmbJalur::DOKUMEN);

        $ganda = SpmbPendaftar::query()->where('spmb_gelombang_id', $g->id)->where('status', '!=', StatusPendaftar::Batal->value)
            ->where(fn ($q) => $q->when($input['nik'] ?? null, fn ($q2, $nik) => $q2->where('nik_hash', Nik::hash($nik)))
                ->orWhere(fn ($q2) => $q2->where('nama', $input['nama'])->whereDate('tanggal_lahir', $input['tanggal_lahir'])))
            ->exists();
        if ($ganda) {
            throw ValidationException::withMessages(['nama' => 'Calon santri ini sudah terdaftar di gelombang yang sama. Gunakan Cek Status dengan nomor pendaftaran.']);
        }

        $p = SpmbPendaftar::query()->create([
            ...collect($input)->only(['spmb_jalur_id', 'tipe_asrama', 'nama', 'jk', 'tempat_lahir', 'tanggal_lahir', 'nisn', 'nik', 'asal_sekolah', 'alamat',
                'wali_nama', 'wali_hubungan', 'wali_phone', 'wali_email', 'catatan_pendaftar', 'ip_hash'])->all(),
            'nomor' => Penomoran::berikut('spmb_pendaftar', 'SPMB-'.$g->buka->format('Y').'-', 5),
            'spmb_gelombang_id' => $g->id,
            'unit_id' => $g->unit_id,
            'status' => StatusPendaftar::Baru,
            'setuju_pada' => now(),
        ]);

        foreach ($berkas as $jenis => $path) {
            $this->simpanBerkas($p, (string) $jenis, (string) $path, $input['nama_berkas'][$jenis] ?? null);
        }

        return ActionResult::ok(
            data: ['id' => $p->id, 'nomor' => $p->nomor],
            subject: $p,
            before: [],
            after: ['nomor' => $p->nomor, 'gelombang' => $g->nama, 'jalur' => $jalur->kode, 'berkas' => array_keys($berkas), 'nik' => $p->nik_akhir !== null ? 'diisi' : null],
            message: "Pendaftaran {$p->nomor} diterima.",
        );
    }
}
