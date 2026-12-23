<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPenugasan;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use Illuminate\Validation\Rule;

/** Tugaskan pegawai pada jabatan yang formasinya belum penuh; jabatan pertama seorang pegawai otomatis menjadi utama, berikutnya rangkap (D-220). R1. */
final class TugaskanPengurus extends Action
{
    use CakupanUnit, MengaturPenugasan;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tugaskan pengurus';
    }

    public function permission(): string
    {
        return 'organisasi.tugaskan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, MasaKhidmat::class, self::id($input, 'masa_khidmat_id'))
            && $this->bolehUnitTarget($actor, StrukturOrganisasi::class, self::id($input, 'struktur_organisasi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'masa_khidmat_id' => ['required', 'integer', Rule::exists('masa_khidmat', 'id')->whereNull('deleted_at')],
            'struktur_organisasi_id' => ['required', 'integer', Rule::exists('struktur_organisasi', 'id')->whereNull('deleted_at')],
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'mulai_at' => ['nullable', 'date_format:Y-m-d'],
            'nomor_sk' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $masa = MasaKhidmat::query()->findOrFail((int) $input['masa_khidmat_id']);
        $jabatan = $this->kunciJabatan((int) $input['struktur_organisasi_id']);
        $this->kunciPegawai([(int) $input['pegawai_id']]);
        $pegawai = $this->calon((int) $input['pegawai_id']);
        $mulai = $input['mulai_at'] ?? $masa->mulai_at->toDateString();

        if ($jabatan->unit_id !== $masa->unit_id) {
            return ActionResult::rejected("Jabatan {$jabatan->jabatan} bukan milik {$masa->penerbit()}.");
        }

        $this->pastikanTerbuka($masa);
        $this->pastikanDalamMasa($masa, $mulai, 'mulai_at');
        $this->pastikanBelumMenjabat($masa, $jabatan, $pegawai);

        if (PenugasanPengurus::query()->where('masa_khidmat_id', $masa->id)->where('struktur_organisasi_id', $jabatan->id)->where('status', StatusPenugasan::Aktif->value)->lockForUpdate()->count() >= $jabatan->formasi) {
            return ActionResult::rejected("Formasi {$jabatan->jabatan} sudah penuh ({$jabatan->formasi} orang). Ganti pengurusnya atau tambah formasi.");
        }

        $p = PenugasanPengurus::query()->create([
            'unit_id' => $masa->unit_id, 'masa_khidmat_id' => $masa->id, 'struktur_organisasi_id' => $jabatan->id, 'pegawai_id' => $pegawai->id, 'mulai_at' => $mulai,
            'selesai_at' => $masa->selesai_at, 'status' => StatusPenugasan::Aktif, 'nomor_sk' => $input['nomor_sk'] ?? null, 'keterangan' => $input['keterangan'] ?? null,
        ]);
        $this->rapikanUtama($masa->id, $pegawai->id);
        $utama = $p->refresh()->is_utama;

        return ActionResult::ok(data: ['id' => $p->id, 'is_utama' => $utama], subject: $p, before: [],
            after: ['jabatan' => $jabatan->jabatan, 'pegawai_id' => $pegawai->id, 'masa_khidmat' => $masa->nama, 'is_utama' => $utama],
            message: "{$pegawai->nama()} ditugaskan sebagai {$jabatan->jabatan}".($utama ? '.' : ' (rangkap jabatan).'));
    }
}
