<?php

namespace App\Support\Dokumen;

use App\Models\Evoting;
use App\Models\Ruang;
use App\Models\SpmbPendaftar;
use App\Models\SuratKeluar;
use App\Models\Yayasan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * PDF layanan Fase 8: surat keluar ber-QR verifikasi publik, label QR lapor kerusakan per ruang, dan kartu
 * pemilih e-voting. Hanya membaca; pencatatan unduhan lewat Action CatatUnduhLayanan.
 */
final class DokumenLayanan
{
    public function __construct(private readonly DokumenSantri $dokumen) {}

    public function suratKeluar(SuratKeluar $s): string
    {
        $s->loadMissing('santri');

        return $this->pdf('dokumen.surat-keluar', [
            'surat' => $s,
            'qr' => $s->kode_verifikasi !== null ? $this->dokumen->qr(route('verifikasi.skl', ['kode' => $s->kode_verifikasi])) : null,
        ]);
    }

    /** @param  Collection<int, Ruang>  $ruang */
    public function labelRuang(Collection $ruang): string
    {
        return $this->pdf('dokumen.label-ruang', [
            'ruang' => $ruang->map(fn (Ruang $r): array => ['nama' => $r->nama, 'kode' => $r->kode, 'gedung' => $r->gedung,
                'qr' => $this->dokumen->qr(route('lapor.form', ['kode' => $r->kode_lapor])), 'url' => route('lapor.form', ['kode' => $r->kode_lapor])])->all(),
        ]);
    }

    public function kartuPemilih(Evoting $e): string
    {
        $e->loadMissing(['pemilih.santri.kelas', 'pemilih.user']);

        return $this->pdf('dokumen.kartu-pemilih', [
            'e' => $e,
            'url' => route('evoting.publik'),
            'qr' => $this->dokumen->qr(route('evoting.publik')),
            'kartu' => $e->pemilih->filter(fn ($p): bool => filled($p->kode) && ! $p->sudah_memilih)->map(fn ($p): array => [
                'nama' => $p->santri->nama ?? $p->user->name ?? '—', 'kelas' => $p->santri?->kelas?->nama, 'kode' => $p->kode,
            ])->values()->all(),
        ]);
    }

    /** Kartu bukti pendaftaran SPMB (nomor besar + QR ke Cek Status). */
    public function buktiSpmb(SpmbPendaftar $p): string
    {
        $p->loadMissing(['gelombang.unit', 'jalur', 'dokumen']);

        return $this->pdf('dokumen.bukti-spmb', ['p' => $p, 'url' => route('spmb.status'), 'qr' => $this->dokumen->qr(route('spmb.status'))]);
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
        ])->setPaper('a4')->output();
    }
}
