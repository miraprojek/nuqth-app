<?php

namespace App\Support\Dokumen;

use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\Unit;
use App\Models\Wali;
use App\Models\Yayasan;
use App\Queries\Pembinaan\ProgresTahfidz;
use App\Support\Tahfidz\Mushaf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * PDF dokumen pembinaan (Fase 5): Surat Panggilan Wali (bernomor, ber-QR) dan Raport Tahfidz (peta 30 juz).
 * Hanya membaca; pencatatan unduhan lewat Action CatatUnduhPembinaan.
 */
final class DokumenPembinaan
{
    public function __construct(
        private readonly DokumenSantri $dokumen,
        private readonly ProgresTahfidz $progres,
    ) {}

    public function suratPanggilan(SuratPanggilan $surat): string
    {
        $surat->loadMissing(['santri.kelas', 'santri.wali', 'penerbit']);
        $santri = $surat->santri;

        return $this->pdf('dokumen.surat-panggilan', [
            'surat' => $surat,
            'santri' => $santri,
            'wali' => $santri->wali->sortByDesc(fn (Wali $w): int => (int) data_get($w, 'pivot.is_utama'))->first(),
            'unitNama' => Unit::query()->whereKey($surat->unit_id)->value('nama'),
            'qr' => $this->dokumen->qr('NUQTH:SP:'.$surat->id.':'.($surat->nomor ?? '')),
        ]);
    }

    public function raportTahfidz(Santri $santri): string
    {
        $santri->loadMissing('kelas');

        return $this->pdf('dokumen.raport-tahfidz', [
            'santri' => $santri,
            'progres' => $this->progres->rinci($santri),
            'juz' => array_map(fn (int $j): array => ['juz' => $j, 'total' => Mushaf::ayatDalamJuz($j)], range(1, Mushaf::JUMLAH_JUZ)),
            'unitNama' => Unit::query()->whereKey($santri->unit_id)->value('nama'),
            'tanggal' => now()->translatedFormat('j F Y'),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));
        $logo = pengaturan('pondok.logo');

        return Pdf::loadView($view, [
            ...$data,
            'pondok' => [
                'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
                'alamat' => (string) pengaturan('pondok.alamat', ''),
                'telepon' => (string) pengaturan('pondok.telepon', ''),
                'email' => (string) pengaturan('pondok.email', ''),
                'kota' => (string) pengaturan('pondok.kota_ttd', ''),
                'logo' => is_string($logo) && $logo !== '' ? $this->dokumen->gambarPublik($logo) : null,
                'yayasan' => Yayasan::query()->value('nama'),
            ],
            'fontArab' => [
                'regular' => str_replace('\\', '/', resource_path('fonts/Amiri-Arabic-Regular.ttf')),
                'bold' => str_replace('\\', '/', resource_path('fonts/Amiri-Arabic-Bold.ttf')),
            ],
        ])->setPaper('a4')->output();
    }
}
