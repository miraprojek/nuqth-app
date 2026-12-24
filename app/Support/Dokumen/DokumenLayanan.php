<?php

namespace App\Support\Dokumen;

use App\Models\Evoting;
use App\Models\Ruang;
use App\Models\SpmbPendaftar;
use App\Models\SuratKeluar;
use Illuminate\Support\Collection;

/**
 * PDF layanan Fase 8: surat keluar ber-QR verifikasi publik, label QR lapor kerusakan per ruang, dan kartu
 * pemilih e-voting. Hanya membaca; pencatatan unduhan lewat Action CatatUnduhLayanan.
 */
final class DokumenLayanan
{
    public function __construct(private readonly DokumenSantri $dokumen, private readonly DokumenAkademik $pdf) {}

    public function suratKeluar(SuratKeluar $s): string
    {
        $s->loadMissing('santri');

        return $this->pdf->pdf('dokumen.surat-keluar', [
            'surat' => $s,
            'kop' => DokumenAkademik::kop(null),
            'qr' => $s->kode_verifikasi !== null ? ['kode' => $s->kode_verifikasi, 'url' => route('verifikasi.skl', ['kode' => $s->kode_verifikasi])] : null,
        ]);
    }

    /** @param  Collection<int, Ruang>  $ruang */
    public function labelRuang(Collection $ruang): string
    {
        return $this->pdf->pdf('dokumen.label-ruang', [
            'kop' => DokumenAkademik::kop(null),
            'ruang' => $ruang->map(fn (Ruang $r): array => ['nama' => $r->nama, 'kode' => $r->kode, 'gedung' => $r->gedung,
                'qr' => $this->dokumen->qr(route('lapor.form', ['kode' => $r->kode_lapor])), 'url' => route('lapor.form', ['kode' => $r->kode_lapor])])->all(),
        ]);
    }

    public function kartuPemilih(Evoting $e): string
    {
        $e->loadMissing(['pemilih.santri.kelas', 'pemilih.user']);

        return $this->pdf->pdf('dokumen.kartu-pemilih', [
            'e' => $e,
            'url' => route('evoting.publik'),
            'kop' => DokumenAkademik::kop(null),
            'kartu' => $e->pemilih->filter(fn ($p): bool => filled($p->kode) && ! $p->sudah_memilih)->map(fn ($p): array => [
                'nama' => $p->santri->nama ?? $p->user->name ?? '—', 'kelas' => $p->santri?->kelas?->nama, 'kode' => $p->kode,
            ])->values()->all(),
        ]);
    }

    /** Kartu bukti pendaftaran SPMB (nomor besar + QR ke Cek Status). */
    public function buktiSpmb(SpmbPendaftar $p): string
    {
        $p->loadMissing(['gelombang.unit', 'jalur', 'dokumen']);

        return $this->pdf->pdf('dokumen.bukti-spmb', ['p' => $p, 'kop' => DokumenAkademik::kop(null), 'url' => route('spmb.status'), 'qr' => $this->dokumen->qr(route('spmb.status'))]);
    }
}
