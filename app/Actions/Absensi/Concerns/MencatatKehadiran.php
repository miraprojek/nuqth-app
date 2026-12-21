<?php

namespace App\Actions\Absensi\Concerns;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\MetodeAbsen;
use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Santri;
use App\Queries\HariEfektif;
use App\Queries\SesiMengajar;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bagian bersama Action absensi santri (harian, sesi, koreksi): aturan entri, anggota kelas,
 * hari efektif, dan penyimpanan massal satu kelas sekaligus (D-034).
 */
trait MencatatKehadiran
{
    /** Maksimal santri per kiriman (kapasitas kelas terbesar + cadangan). */
    protected const MAKS_ENTRI = 200;

    /**
     * @return array<string, mixed>
     */
    protected function aturanEntri(): array
    {
        return [
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'entri' => ['required', 'array', 'min:1', 'max:'.self::MAKS_ENTRI],
            'entri.*.santri_id' => ['required', 'integer', 'distinct'],
            'entri.*.status' => ['required', Rule::enum(StatusKehadiran::class)],
            'entri.*.keterangan' => ['nullable', 'string', 'max:255'],
            'entri.*.bukti' => ['nullable', 'string', 'max:255'],
            'entri.*.metode' => ['nullable', Rule::in([MetodeAbsen::Manual->value, MetodeAbsen::Qr->value])],
            'entri.*.izin_santri_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Santri aktif di kelas (tanpa cakupan; hak diperiksa di authorize), per id. Absensi sesi memakai semua
     * peserta rombel; absensi harian hanya rombel utama agar santri dua rombel tidak tercatat dua kali sehari (D-135).
     *
     * @return Collection<int, Santri>
     */
    protected function anggotaKelas(int $kelasId, bool $utamaSaja = false): Collection
    {
        return Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->when($utamaSaja, fn (Builder $q) => $q->where('kelas_id', $kelasId), fn (Builder $q) => $q->anggotaRombel($kelasId))
            ->where('status', StatusSantri::Aktif->value)
            ->get(['id', 'nama', 'kelas_id', 'unit_id'])
            ->keyBy('id');
    }

    /**
     * @param  list<array<string, mixed>>  $entri
     * @param  Collection<int, Santri>  $anggota
     */
    protected function pastikanAnggota(array $entri, Collection $anggota, string $namaKelas, string $awalan = 'entri'): void
    {
        $asing = [];

        foreach ($entri as $i => $e) {
            if (! $anggota->has((int) $e['santri_id'])) {
                $asing["{$awalan}.{$i}.santri_id"] = [istilah('santri')." #{$e['santri_id']} bukan anggota aktif kelas {$namaKelas}."];
            }
        }

        if ($asing !== []) {
            throw ValidationException::withMessages($asing);
        }
    }

    /** Hari efektif (bukan libur/bukan hari sekolah) — absen di hari libur ditolak. */
    protected function pastikanHariEfektif(CarbonImmutable $tanggal, int $unitId): void
    {
        $alasan = app(HariEfektif::class)->alasanTidakEfektif($tanggal, $unitId);

        if ($alasan !== null) {
            throw ValidationException::withMessages(['tanggal' => "{$alasan} Absensi tidak dicatat pada hari tidak efektif."]);
        }
    }

    /**
     * Pencatatan biasa hanya untuk hari ini; hari yang sudah lewat lewat Koreksi Absensi (R2).
     * Sistem (seeder/impor) boleh mengisi tanggal lampau.
     */
    protected function pastikanHariIni(Actor $actor, CarbonImmutable $tanggal): void
    {
        $hariIni = CarbonImmutable::today();

        if ($tanggal->greaterThan($hariIni)) {
            throw ValidationException::withMessages(['tanggal' => 'Absensi untuk hari yang belum terjadi tidak dapat dicatat.']);
        }

        if ($tanggal->lessThan($hariIni) && ! $actor->isSystem()) {
            throw ValidationException::withMessages(['tanggal' => 'Absensi hari yang sudah lewat hanya bisa diubah lewat Koreksi Absensi (dengan alasan).']);
        }
    }

    /** Actor boleh mengakses kelas ini: unitnya, dan (bila dibatasi kelas) termasuk kelasnya. */
    protected function bolehKelas(Actor $actor, ?Kelas $kelas): bool
    {
        if ($kelas === null) {
            return true; // biar validasi yang menolak
        }

        if (! AksesUnit::boleh($actor, $kelas->unit_id)) {
            return false;
        }

        $ids = AksesKelas::ids($actor);

        return $ids === null || in_array($kelas->id, $ids, true);
    }

    /**
     * Staf berakses seluruh unit (pemegang `santri.view`, mis. admin unit/kurikulum) atau sistem.
     * Selain itu (ustadz, wali kelas, peran kustom) hanya kelas/sesi miliknya sendiri.
     */
    protected function aksesSeluruhUnit(Actor $actor): bool
    {
        return $actor->isSystem() || $actor->can(AksesKelas::IZIN_UNIT);
    }

    /** Sesi boleh dicatat: staf seunit, atau pengampu/pengganti sesi itu pada tanggalnya. */
    protected function bolehSesi(Actor $actor, ?Jadwal $jadwal, CarbonImmutable $tanggal): bool
    {
        if ($jadwal === null) {
            return true;
        }

        if ($this->aksesSeluruhUnit($actor)) {
            $unitId = Kelas::query()->withoutGlobalScopes()->whereKey($jadwal->kelas_id)->value('unit_id');

            return AksesUnit::boleh($actor, is_numeric($unitId) ? (int) $unitId : null);
        }

        return app(SesiMengajar::class)->boleh($this->pegawaiActor($actor), $jadwal, $tanggal);
    }

    /** Sesi hanya pada hari jadwalnya. */
    protected function pastikanHariJadwal(Jadwal $jadwal, CarbonImmutable $tanggal): void
    {
        if ($tanggal->isoWeekday() !== $jadwal->hari->value) {
            throw ValidationException::withMessages(['tanggal' => "Sesi ini terjadwal hari {$jadwal->hari->getLabel()}, bukan {$tanggal->translatedFormat('l')}."]);
        }
    }

    /** @param array<string, mixed> $input */
    protected static function tanggalInput(array $input): CarbonImmutable
    {
        $nilai = $input['tanggal'] ?? null;

        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) === 1 ? CarbonImmutable::parse($nilai) : CarbonImmutable::today();
    }

    protected function pegawaiActor(Actor $actor): ?int
    {
        return $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);
    }

    /**
     * Simpan entri satu kelas: baris baru di-insert massal, baris lama hanya diubah bila berbeda.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $kunci  kolom pengenal selain santri_id (mis. tanggal, jadwal_id)
     * @param  array<string, mixed>  $tetap  kolom yang sama untuk semua baris baru
     * @param  list<array<string, mixed>>  $entri
     * @return array{baru: int, diubah: int, perubahan: array<int, string>, ringkasan: array<string, int>}
     */
    protected function simpanEntri(string $model, array $kunci, array $tetap, array $entri, Actor $actor): array
    {
        /** @var Builder<Model> $query */
        $query = $model::query()->withoutGlobalScopes();

        foreach ($kunci as $kolom => $nilai) {
            $query->where($kolom, $nilai);
        }

        $lama = $query->whereIn('santri_id', array_map(fn (array $e): int => (int) $e['santri_id'], $entri))->get()->keyBy('santri_id');

        $sekarang = now();
        $adaWaktuScan = in_array('waktu_scan', (new $model)->getFillable(), true);
        $baru = [];
        $perubahan = [];
        $ringkasan = array_fill_keys(array_map(fn (StatusKehadiran $s): string => $s->value, StatusKehadiran::cases()), 0);

        foreach ($entri as $e) {
            $santriId = (int) $e['santri_id'];
            $status = StatusKehadiran::from((string) $e['status']);
            $ringkasan[$status->value]++;
            $metode = $e['metode'] ?? MetodeAbsen::Manual->value;
            $nilai = [
                'status' => $status->value,
                'keterangan' => ($e['keterangan'] ?? null) ?: null,
                'metode' => $metode,
                'izin_santri_id' => isset($e['izin_santri_id']) ? (int) $e['izin_santri_id'] : null,
            ];

            if (array_key_exists('bukti', $e) && $e['bukti'] !== null) {
                $nilai['bukti'] = $e['bukti'];
            }

            $waktuScan = $metode === MetodeAbsen::Qr->value ? $sekarang : null;

            /** @var Model|null $baris */
            $baris = $lama->get($santriId);

            if ($baris === null) {
                $baru[] = [
                    ...$tetap,
                    ...$kunci,
                    'santri_id' => $santriId,
                    'bukti' => $nilai['bukti'] ?? null,
                    ...$nilai,
                    ...($adaWaktuScan ? ['waktu_scan' => $waktuScan] : []),
                    'kanal' => $actor->channel->value,
                    'dicatat_oleh' => $actor->userId,
                    'created_by' => $actor->userId,
                    'updated_by' => $actor->userId,
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ];

                continue;
            }

            $statusLama = $baris->getAttribute('status');
            $statusLama = $statusLama instanceof StatusKehadiran ? $statusLama->value : (string) $statusLama;
            $baris->fill($nilai);

            if ($adaWaktuScan && $waktuScan !== null && $baris->getAttribute('waktu_scan') === null) {
                $baris->setAttribute('waktu_scan', $waktuScan);
            }

            if ($baris->isDirty()) {
                if ($statusLama !== $status->value) {
                    $perubahan[$santriId] = "{$statusLama} → {$status->value}";
                }

                $baris->setAttribute('kanal', $actor->channel->value);
                $baris->setAttribute('dicatat_oleh', $actor->userId);
                $baris->save();

                $perubahan[$santriId] ??= 'keterangan diubah';
            }
        }

        foreach (array_chunk($baru, 100) as $potongan) {
            $model::query()->insert($potongan);
        }

        return ['baru' => count($baru), 'diubah' => count($perubahan), 'perubahan' => $perubahan, 'ringkasan' => array_filter($ringkasan)];
    }

    /**
     * @param  array{baru: int, diubah: int, perubahan: array<int, string>, ringkasan: array<string, int>}  $hasil
     * @param  array<string, mixed>  $tambahan  data audit tambahan (mis. alasan koreksi)
     */
    protected function hasilAbsensi(array $hasil, Model $subjek, CarbonInterface $tanggal, string $judul, array $tambahan = []): ActionResult
    {
        $data = [
            'tanggal' => $tanggal->toDateString(),
            'baru' => $hasil['baru'],
            'diubah' => $hasil['diubah'],
            'ringkasan' => $hasil['ringkasan'],
        ];

        if ($hasil['baru'] === 0 && $hasil['diubah'] === 0) {
            return ActionResult::ok(data: $data, before: [], after: [], warnings: ['Tidak ada perubahan.'], message: 'Tidak ada perubahan.');
        }

        $ringkas = collect($hasil['ringkasan'])->map(fn (int $n, string $s): string => ucfirst($s)." {$n}")->implode(', ');

        return ActionResult::ok(
            data: $data,
            subject: $subjek,
            before: $hasil['perubahan'] === [] ? [] : ['perubahan' => array_map(fn (string $p): string => explode(' → ', $p)[0], $hasil['perubahan'])],
            after: ['tanggal' => $tanggal->toDateString(), 'baru' => $hasil['baru'], 'ringkasan' => $hasil['ringkasan'], 'perubahan' => $hasil['perubahan'], ...$tambahan],
            message: "{$judul} tersimpan: {$ringkas}.",
        );
    }
}
