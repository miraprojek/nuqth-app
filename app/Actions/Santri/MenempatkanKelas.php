<?php

namespace App\Actions\Santri;

use App\Enums\StatusKelasSantri;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use Illuminate\Validation\ValidationException;

/** Penempatan kelas pertama untuk santri baru (BuatSantri, ImporSantri). */
trait MenempatkanKelas
{
    protected function kelasUntukSantriBaru(int $kelasId, int $unitId, int $tambahan, string $kunci = 'kelas_id'): Kelas
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->with('tahunAjaran')->findOrFail($kelasId);

        if ($kelas->unit_id !== $unitId) {
            throw ValidationException::withMessages([$kunci => "Kelas {$kelas->nama} milik unit lain."]);
        }

        if ($kelas->tahunAjaran->isDitutup()) {
            throw ValidationException::withMessages([$kunci => "Tahun ajaran kelas {$kelas->nama} sudah ditutup."]);
        }

        $terisi = $kelas->jumlahAnggotaAktif();

        if ($terisi + $tambahan > $kelas->kapasitas) {
            throw ValidationException::withMessages([$kunci => "Kelas {$kelas->nama} penuh ({$terisi}/{$kelas->kapasitas})."]);
        }

        return $kelas;
    }

    protected function masukkanKeKelas(Santri $santri, Kelas $kelas, string $tanggal): void
    {
        KelasSantri::query()->create([
            'kelas_id' => $kelas->id,
            'santri_id' => $santri->id,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'status' => StatusKelasSantri::Aktif,
            'mulai' => $tanggal,
        ]);

        $santri->kelas_id = $kelas->id;
        $santri->save();
    }
}
