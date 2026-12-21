<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisMutasi;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MutasiSantri as Mutasi;
use App\Models\Santri;
use App\Models\Unit;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesUnit;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mutasi santri dengan nomor surat (SPEC §6.1):
 * - masuk: santri dari sekolah lain (atau kembali) → status aktif;
 * - keluar: status mutasi_keluar/keluar, riwayat kelas aktif ditutup;
 * - pindah_unit: pindah ke unit lain dalam yayasan, opsional langsung ke kelas tujuan.
 * R3 (mengubah status santri; tidak untuk agent).
 */
final class MutasiSantri extends Action
{
    use CakupanUnit, MenempatkanKelas;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Mutasi '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'mutasi.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $tujuan = ($input['jenis'] ?? null) === JenisMutasi::PindahUnit->value
            ? AksesUnit::boleh($actor, self::id($input, 'unit_tujuan_id'))
            : true;

        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'))
            && $tujuan;
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', Rule::enum(JenisMutasi::class)],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
            'sekolah_asal' => ['required_if:jenis,masuk', 'nullable', 'string', 'max:150'],
            'sekolah_tujuan' => ['nullable', 'string', 'max:150'],
            'status_akhir' => ['sometimes', Rule::in([StatusSantri::MutasiKeluar->value, StatusSantri::Keluar->value])],
            'unit_tujuan_id' => ['required_if:jenis,pindah_unit', 'nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'kelas_tujuan_id' => ['nullable', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'nis_baru' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\/\-]+$/'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
        $jenis = JenisMutasi::from((string) $input['jenis']);
        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $before = ['status' => $santri->status->value, 'unit_id' => $santri->unit_id, 'kelas_id' => $santri->kelas_id, 'nis' => $santri->nis];

        $data = [
            'santri_id' => $santri->id,
            'jenis' => $jenis,
            'tanggal' => $tanggal,
            'alasan' => $input['alasan'],
            'sekolah_asal' => $input['sekolah_asal'] ?? null,
            'sekolah_tujuan' => $input['sekolah_tujuan'] ?? null,
            'unit_asal_id' => $santri->unit_id,
            'unit_tujuan_id' => null,
        ];

        match ($jenis) {
            JenisMutasi::Masuk => $this->masuk($santri),
            JenisMutasi::Keluar => $this->keluar($santri, $tanggal, (string) ($input['status_akhir'] ?? StatusSantri::MutasiKeluar->value), (string) $input['alasan']),
            JenisMutasi::PindahUnit => $data['unit_tujuan_id'] = $this->pindahUnit($santri, $tanggal, $input),
        };

        if ($jenis === JenisMutasi::Masuk) {
            $data['unit_asal_id'] = null;
            $data['unit_tujuan_id'] = $santri->unit_id;
        }

        $mutasi = Mutasi::query()->create([...$data, 'nomor_surat' => $this->nomorSurat($tanggal)]);
        $santri->refresh();

        return ActionResult::ok(
            data: ['id' => $mutasi->id, 'nomor_surat' => $mutasi->nomor_surat],
            subject: $mutasi,
            before: $before,
            after: [
                'jenis' => $jenis->value,
                'nomor_surat' => $mutasi->nomor_surat,
                'status' => $santri->status->value,
                'unit_id' => $santri->unit_id,
                'kelas_id' => $santri->kelas_id,
                'nis' => $santri->nis,
            ],
            message: "{$jenis->getLabel()} {$santri->nama} dicatat dengan nomor surat {$mutasi->nomor_surat}.",
        );
    }

    private function masuk(Santri $santri): void
    {
        if ($santri->status !== StatusSantri::Aktif) {
            $santri->update(['status' => StatusSantri::Aktif, 'tanggal_keluar' => null]);
        }
    }

    private function keluar(Santri $santri, string $tanggal, string $status, string $alasan): void
    {
        if (! in_array($santri->status, [StatusSantri::Aktif, StatusSantri::Cuti], true)) {
            throw ValidationException::withMessages(['santri_id' => "{$santri->nama} sudah berstatus {$santri->status->getLabel()}."]);
        }

        $this->tutupKelasAktif($santri, $tanggal, $alasan);
        $santri->update(['status' => $status, 'tanggal_keluar' => $tanggal, 'kelas_id' => null]);
    }

    /** @param array<string, mixed> $input */
    private function pindahUnit(Santri $santri, string $tanggal, array $input): int
    {
        $tujuan = (int) $input['unit_tujuan_id'];

        if ($tujuan === $santri->unit_id) {
            throw ValidationException::withMessages(['unit_tujuan_id' => 'Unit tujuan sama dengan unit sekarang.']);
        }

        if (! in_array($santri->status, [StatusSantri::Aktif, StatusSantri::Cuti], true)) {
            throw ValidationException::withMessages(['santri_id' => "{$santri->nama} berstatus {$santri->status->getLabel()}."]);
        }

        $nis = (string) ($input['nis_baru'] ?? $santri->nis);

        if (Santri::query()->withoutGlobalScopes()->where('unit_id', $tujuan)->where('nis', $nis)->exists()) {
            throw ValidationException::withMessages(['nis_baru' => "NIS {$nis} sudah dipakai di unit tujuan. Isi NIS baru."]);
        }

        $kelas = isset($input['kelas_tujuan_id']) ? $this->kelasUntukSantriBaru((int) $input['kelas_tujuan_id'], $tujuan, 1, 'kelas_tujuan_id') : null;

        // Rombel jalur lain di unit ketiga (mis. rombel pondok saat pindah SMP → SMK) tetap berjalan (D-136).
        $tipeTujuan = TipeRombel::bawaan(Unit::query()->withoutGlobalScopes()->findOrFail($tujuan)->jenjang);
        $kelasUnitAsal = Kelas::query()->withoutGlobalScopes()->where('unit_id', $santri->unit_id)->select('id');
        $this->tutupKelasAktif($santri, $tanggal, 'Pindah unit', fn ($q) => $q->where(fn ($w) => $w->whereIn('kelas_id', $kelasUnitAsal)->orWhere('tipe_rombel', $tipeTujuan->value)));
        $santri->update(['unit_id' => $tujuan, 'nis' => $nis, 'kelas_id' => null, 'status' => StatusSantri::Aktif]);
        AnggotaRombel::segarkanUtama($santri);

        if ($kelas !== null) {
            $this->masukkanKeKelas($santri, $kelas, $tanggal);
        }

        return $tujuan;
    }

    private function tutupKelasAktif(Santri $santri, string $tanggal, string $keterangan, ?Closure $hanya = null): void
    {
        KelasSantri::query()
            ->when($hanya !== null, $hanya)
            ->where('santri_id', $santri->id)
            ->where('status', StatusKelasSantri::Aktif->value)
            ->update(['status' => StatusKelasSantri::Pindah->value, 'selesai' => $tanggal, 'keterangan' => mb_substr($keterangan, 0, 255), 'updated_at' => now()]);
    }

    /** Mis. 007/PP-DN/MTS/XII/2026 — urut per tahun. */
    private function nomorSurat(string $tanggal): string
    {
        $tgl = Carbon::parse($tanggal);
        $urut = Mutasi::query()->withTrashed()->whereYear('tanggal', $tgl->year)->count() + 1;
        $kode = (string) (pengaturan('pondok.kode_surat') ?: 'PP');
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$tgl->month - 1];

        do {
            $nomor = sprintf('%03d/%s/MTS/%s/%d', $urut++, $kode, $romawi, $tgl->year);
        } while (Mutasi::query()->withTrashed()->where('nomor_surat', $nomor)->exists());

        return $nomor;
    }
}
