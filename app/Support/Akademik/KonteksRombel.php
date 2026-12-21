<?php

namespace App\Support\Akademik;

use App\Enums\RumpunMapel;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\Santri;
use App\Models\User;
use App\Support\AksesKelas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Konteks kelas menurut rumpun mapel (Tahap 12B, D-136): rombel, wali kelas, dan peserta yang tampil
 * mengikuti mapel yang dipilih. Sekaligus satu-satunya aturan kemurnian rombel.
 *
 * @phpstan-type Konteks array{kelas: Kelas, tipe: TipeRombel, label: string, wali: string|null, peserta: list<array{id: int, nis: string, nama: string}>}
 */
final class KonteksRombel
{
    /** Rombel pondok hanya memuat mapel kepesantrenan; rombel formal hanya umum/kejuruan/P5. */
    public static function pastikanMurni(Kelas $kelas, Mapel $mapel, string $kunci = 'mapel_id'): void
    {
        if ($kelas->tipe_rombel->menerima($mapel->rumpun)) {
            return;
        }

        throw ValidationException::withMessages([$kunci => sprintf(
            '%s adalah mapel %s, sedangkan %s rombel %s. Pilih rombel %s.',
            $mapel->nama, $mapel->rumpun->getLabel(), $kelas->nama, $kelas->tipe_rombel->getLabel(), $mapel->rumpun->tipeRombel()->getLabel(),
        )]);
    }

    /** Mapel 0 SKS (mis. Dictation) terintegrasi ke mapel lain: tidak punya slot jadwal sendiri. */
    public static function pastikanTerjadwal(Mapel $mapel, string $kunci = 'mapel_kelas_id'): void
    {
        if ($mapel->bobot_sks === 0) {
            throw ValidationException::withMessages([$kunci => "{$mapel->nama} berbobot 0 SKS (terintegrasi), jadi tidak dijadwalkan tersendiri."]);
        }
    }

    /**
     * Rombel santri yang berlaku untuk mapel ini; null bila santri tidak punya rombel jalur itu
     * (mis. siswa formal murni dibuka dari mapel TMI).
     *
     * @return Konteks|null
     */
    public static function untukSantri(Santri $santri, Mapel $mapel): ?array
    {
        $kelas = AnggotaRombel::perTipe($santri)[$mapel->rumpun->tipeRombel()->value] ?? null;

        return $kelas === null ? null : self::untukKelas($kelas);
    }

    /** @return Konteks */
    public static function untukKelas(Kelas $kelas): array
    {
        $kelas->loadMissing([
            'unit' => fn ($q) => $q->withoutGlobalScopes(),
            'tahunAjaran' => fn ($q) => $q->withoutGlobalScopes(),
            'waliKelas' => fn ($q) => $q->withoutGlobalScopes()->with('user'),
        ]);

        return [
            'kelas' => $kelas,
            'tipe' => $kelas->tipe_rombel,
            'label' => $kelas->labelLengkap(),
            'wali' => $kelas->waliKelas?->nama(),
            'peserta' => array_values(Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->anggotaRombel($kelas->id)
                ->where('status', StatusSantri::Aktif->value)->orderBy('nama')->get(['id', 'nis', 'nama'])
                ->map(fn (Santri $s): array => ['id' => $s->id, 'nis' => $s->nis, 'nama' => $s->nama])->all()),
        ];
    }

    /**
     * Rumpun yang diampu guru pada tahun ajaran aktif: filter bawaan daftar kelas & jadwalnya. [] = bukan pengampu.
     *
     * @return list<RumpunMapel>
     */
    public static function rumpunGuru(User $user): array
    {
        $pegawai = AksesKelas::pegawaiId($user->id);

        if ($pegawai === null) {
            return [];
        }

        $rumpun = DB::table('mapel_kelas as mk')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->join('kelas as k', 'k.id', '=', 'mk.kelas_id')->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->where('mk.pegawai_id', $pegawai)->where('ta.is_aktif', true)->whereNull('k.deleted_at')->whereNull('m.deleted_at')
            ->distinct()->pluck('m.rumpun')->all();

        return array_values(array_filter(RumpunMapel::cases(), fn (RumpunMapel $r): bool => in_array($r->value, $rumpun, true)));
    }

    /** Tipe rombel bawaan untuk filter pengguna ini: null bila mengampu kedua jalur atau bukan pengampu. */
    public static function tipeBawaan(User $user): ?TipeRombel
    {
        $tipe = array_unique(array_map(fn (RumpunMapel $r): string => $r->tipeRombel()->value, self::rumpunGuru($user)));

        return count($tipe) === 1 ? TipeRombel::from((string) reset($tipe)) : null;
    }
}
