<?php

namespace App\Actions\Bk\Concerns;

use App\Enums\StatusSuratPanggilan;
use App\Models\SuratPanggilan;
use App\Models\Unit;
use App\Support\Dokumen\DokumenPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Penomoran, jadwal bawaan, dan PDF surat panggilan wali. PDF ditulis setelah transaksi commit
 * (dry-run/rollback tidak meninggalkan berkas).
 */
trait MenerbitkanSurat
{
    public const DISK_SURAT = 'local';

    protected function nomorSurat(int $unitId, Carbon $tanggal): string
    {
        $kodeUnit = (string) (Unit::query()->whereKey($unitId)->value('kode') ?? 'U');
        $kode = (string) (pengaturan('pondok.kode_surat') ?: 'PP');
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$tanggal->month - 1];
        $urut = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()
            ->where('unit_id', $unitId)->whereNotNull('nomor')->whereYear('diterbitkan_pada', $tanggal->year)->count() + 1;

        do {
            $nomor = sprintf('%03d/%s/BK-%s/%s/%d', $urut++, $kode, $kodeUnit, $romawi, $tanggal->year);
        } while (SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->where('nomor', $nomor)->exists());

        return $nomor;
    }

    /** Jadwal bawaan: N hari kerja (Senin–Kamis, Sabtu) setelah hari ini pada jam pengaturan. */
    protected function jadwalBawaan(?Carbon $dari = null): Carbon
    {
        $hari = max(1, (int) pengaturan('bk.jeda_panggilan_hari', 3));
        [$jam, $menit] = array_map('intval', explode(':', (string) pengaturan('bk.jam_panggilan', '09:00')) + [1 => 0]);
        $tgl = ($dari ?? now())->copy()->startOfDay();

        while ($hari > 0) {
            $tgl->addDay();
            if (! $tgl->isFriday() && ! $tgl->isSunday()) {
                $hari--;
            }
        }

        return $tgl->setTime($jam, $menit);
    }

    protected function terbitkan(SuratPanggilan $surat, ?int $penerbitId): void
    {
        $surat->forceFill([
            'nomor' => $surat->nomor ?? $this->nomorSurat($surat->unit_id, now()),
            'status' => StatusSuratPanggilan::Terbit,
            'diterbitkan_pada' => now(),
            'diterbitkan_oleh' => $penerbitId,
            'pdf_path' => "pembinaan/surat-panggilan/{$surat->id}.pdf",
        ])->save();

        $id = $surat->id;

        DB::afterCommit(function () use ($id): void {
            $s = SuratPanggilan::query()->withoutGlobalScopes(['unit', 'kelas'])->find($id);

            if ($s !== null && $s->pdf_path !== null) {
                Storage::disk(self::DISK_SURAT)->put($s->pdf_path, app(DokumenPembinaan::class)->suratPanggilan($s));
            }
        });
    }
}
