<?php

namespace App\Actions\Organisasi;

use App\Enums\StatusMasaKhidmat;
use App\Enums\StatusPenugasan;
use App\Models\MasaKhidmat;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use Illuminate\Validation\ValidationException;

/** Langkah bersama Action penugasan (D-220). Urutan kunci: jabatan, pegawai urut `id`, penugasan. Baca ulang setelah kunci memakai `lockForUpdate` supaya tidak membaca snapshot lama. */
trait MengaturPenugasan
{
    private function kunciJabatan(int $id): StrukturOrganisasi
    {
        return StrukturOrganisasi::query()->lockForUpdate()->findOrFail($id);
    }

    /** @param  list<int>  $ids */
    private function kunciPegawai(array $ids): void
    {
        Pegawai::query()->withoutGlobalScope('unit')->withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** Pegawai aktif dalam cakupan pengguna: unit sendiri atau pegawai pondok tanpa unit. */
    private function calon(int $id): Pegawai
    {
        return Pegawai::query()->with('user')->where('is_aktif', true)->find($id) ?? throw ValidationException::withMessages(['pegawai_id' => 'Pegawai tidak aktif atau di luar unit Anda.']);
    }

    private function pastikanTerbuka(MasaKhidmat $masa): void
    {
        if ($masa->status === StatusMasaKhidmat::Selesai) {
            throw ValidationException::withMessages(['masa_khidmat_id' => "Masa khidmat {$masa->nama} sudah selesai."]);
        }
    }

    private function pastikanDalamMasa(MasaKhidmat $masa, string $tanggal, string $kunci): void
    {
        if ($tanggal < $masa->mulai_at->toDateString() || ($masa->selesai_at !== null && $tanggal > $masa->selesai_at->toDateString())) {
            throw ValidationException::withMessages([$kunci => "Tanggal harus di dalam masa khidmat {$masa->rentang()}."]);
        }
    }

    private function pastikanBelumMenjabat(MasaKhidmat $masa, StrukturOrganisasi $jabatan, Pegawai $pegawai): void
    {
        if (PenugasanPengurus::query()->where('kunci_aktif', "{$masa->id}-{$jabatan->id}-{$pegawai->id}")->exists()) {
            throw ValidationException::withMessages(['pegawai_id' => "{$pegawai->nama()} sudah menjabat {$jabatan->jabatan}."]);
        }
    }

    /** Tepat satu jabatan utama: bila tidak ada, jabatan aktif tertua menjadi utama. */
    private function rapikanUtama(int $masaId, int $pegawaiId): void
    {
        $aktif = PenugasanPengurus::query()->withoutGlobalScope('unit')->where('masa_khidmat_id', $masaId)->where('pegawai_id', $pegawaiId)->where('status', StatusPenugasan::Aktif->value)->orderBy('id')->lockForUpdate()->get();

        if ($aktif->isNotEmpty() && ! $aktif->contains('is_utama', true)) {
            $aktif->first()->update(['is_utama' => true]);
        }
    }
}
