<?php

namespace App\Queries\Ijazah;

use App\Accounting\Rupiah;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusLayanan;
use App\Enums\StatusTagihan;
use App\Enums\SyaratIjazah;
use App\Enums\TipeRombel;
use App\Models\KamarPenghuni;
use App\Models\KelasSantri;
use App\Models\PengaturanIjazah;
use App\Models\PerpustakaanPinjam;
use App\Models\Santri;
use App\Models\SarprasPeminjaman;
use App\Models\Tagihan;
use App\Models\Unit;
use App\Queries\Transkrip\DataTranskrip;
use App\Queries\Transkrip\NilaiKelasAkhir;
use App\Support\Keuangan\SaldoSantri;

/**
 * Menghitung syarat bebas tanggungan ijazah langsung dari sumbernya (Tahap 12D-2). Tidak menulis apa pun.
 *
 * @phpstan-type Hasil array{terpenuhi: bool, nominal: int, rincian: list<string>}
 */
final class PeriksaClearance
{
    public function __construct(private readonly DataTranskrip $transkrip, private readonly NilaiKelasAkhir $akhir) {}

    /**
     * @param  array{nama_ayah?: string|null, tempat_lahir?: string|null}|null  $arab
     * @return array<string, Hasil> kode syarat → hasil, hanya syarat yang aktif di unit
     */
    public function untuk(Santri $santri, Unit $unit, ?array $arab = null): array
    {
        $hasil = [];

        foreach (PengaturanIjazah::untukUnit($unit->id)->syaratAktif() as $s) {
            $hasil[$s->value] = match ($s) {
                SyaratIjazah::Tunggakan => $this->tunggakan($santri),
                SyaratIjazah::Akademik => $this->akademik($santri, $unit),
                SyaratIjazah::DataDiri => $this->dataDiri($santri, $arab ?? []),
                SyaratIjazah::Perpustakaan => $this->perpustakaan($santri),
                SyaratIjazah::Sarpras => $this->sarpras($santri),
                SyaratIjazah::Asrama => $this->asrama($santri),
                SyaratIjazah::Koperasi => $this->koperasi($santri),
            };
        }

        return $hasil;
    }

    /** @return Hasil tagihan terbuka dari semua unit, bukan hanya unit penerbit */
    private function tunggakan(Santri $santri): array
    {
        $rincian = [];
        $total = 0;

        foreach (Tagihan::query()->withoutGlobalScopes(['unit'])->with('jenis')->where('santri_id', $santri->id)
            ->whereIn('status', [StatusTagihan::Belum->value, StatusTagihan::Sebagian->value])->orderBy('jatuh_tempo')->get() as $t) {
            if ($t->sisa() > 0) {
                $total += $t->sisa();
                $rincian[] = "{$t->jenis->nama} {$t->periode}: ".Rupiah::format($t->sisa());
            }
        }

        return self::hasil($rincian, $total);
    }

    /** @return Hasil */
    private function akademik(Santri $santri, Unit $unit): array
    {
        $rincian = [];

        $riwayat = KelasSantri::query()->where('santri_id', $santri->id)->where('tipe_rombel', TipeRombel::PondokTmi->value)
            ->whereHas('kelas', fn ($q) => $q->withoutGlobalScopes()->where('unit_id', $unit->id))->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])->get();

        if ($riwayat->doesntContain(fn (KelasSantri $k): bool => $k->status === StatusKelasSantri::Lulus)) {
            $rincian[] = 'Belum berstatus lulus pada jalur Pondok.';
        }

        $t = $this->transkrip->untuk($santri, $unit, TipeRombel::PondokTmi);

        // Santri pindahan tidak punya rapor sebelum masuk: yang dituntut hanya tingkat yang benar-benar pernah ditempuh.
        $wajib = $t === null ? 0 : min($t['semester_maks'], $riwayat->pluck('kelas.tingkat')->unique()->count() * 2);

        if ($t === null || $t['semester_terisi'] < $wajib) {
            $rincian[] = $t === null ? 'Belum ada rapor final.' : "Rapor final baru {$t['semester_terisi']} dari {$wajib} semester yang ditempuh.";
        }

        $p = PengaturanIjazah::untukUnit($unit->id);
        $kelas = $riwayat->filter(fn (KelasSantri $k): bool => $k->kelas->tingkat === NilaiKelasAkhir::TINGKAT)->sortBy('mulai')->last()?->kelas;

        if ($p->wajib_nihai) {
            array_push($rincian, ...($kelas === null ? ["Belum menempuh kelas akhir untuk Ujian Niha'i."] : $this->akhir->nihaiBelumTuntas($santri->id, $kelas)));
        }

        if ($p->wajib_praktik) {
            array_push($rincian, ...($kelas === null ? ['Belum menempuh kelas akhir untuk Ujian Praktik.'] : $this->akhir->praktikBelumTuntas($santri->id, $kelas)));
        }

        return self::hasil($rincian);
    }

    /**
     * @param  array{nama_ayah?: string|null, tempat_lahir?: string|null}  $arab
     * @return Hasil
     */
    private function dataDiri(Santri $santri, array $arab): array
    {
        return self::hasil(array_keys(array_filter([
            'Nama berbahasa Arab belum diisi.' => blank($santri->nama_arab),
            'Tempat atau tanggal lahir belum diisi.' => blank($santri->tempat_lahir) || $santri->tanggal_lahir === null,
            'Pas foto belum ada.' => blank($santri->foto),
            'Nama ayah berbahasa Arab belum diisi verifikator akademik.' => blank($arab['nama_ayah'] ?? null),
            'Tempat lahir berbahasa Arab belum diisi verifikator akademik.' => blank($arab['tempat_lahir'] ?? null),
        ])));
    }

    /** @return Hasil */
    private function perpustakaan(Santri $santri): array
    {
        $rincian = [];
        $denda = 0;

        foreach (PerpustakaanPinjam::query()->where('santri_id', $santri->id)
            ->where(fn ($q) => $q->whereNull('tanggal_kembali')->orWhere(fn ($d) => $d->where('denda', '>', 0)->where('status_denda', 'belum')))->get() as $p) {
            $denda += $p->status_denda === 'belum' ? $p->denda : 0;
            $rincian[] = $p->tanggal_kembali === null ? 'Buku dipinjam '.$p->tanggal_pinjam->format('d/m/Y').' belum kembali.' : 'Denda '.Rupiah::format($p->denda).' belum dibayar.';
        }

        return self::hasil($rincian, $denda);
    }

    /** @return Hasil */
    private function sarpras(Santri $santri): array
    {
        $terbuka = $santri->user_id === null ? collect() : SarprasPeminjaman::query()->where('peminjam_id', $santri->user_id)
            ->whereIn('status', [StatusLayanan::Disetujui->value, StatusLayanan::Dipinjam->value])->whereNull('dikembalikan_pada')->get();

        return self::hasil($terbuka->map(fn (SarprasPeminjaman $p): string => "Peminjaman \"{$p->keperluan}\" belum dikembalikan.")->values()->all());
    }

    /** @return Hasil */
    private function asrama(Santri $santri): array
    {
        return self::hasil(KamarPenghuni::query()->where('santri_id', $santri->id)->whereNull('selesai')->exists() ? ['Masih tercatat sebagai penghuni kamar.'] : []);
    }

    /** @return Hasil */
    private function koperasi(Santri $santri): array
    {
        $saldo = SaldoSantri::saldo($santri->id);

        return self::hasil($saldo < 0 ? ['Saldo tabungan minus '.Rupiah::format(-$saldo).'.'] : [], max(0, -$saldo));
    }

    /**
     * @param  list<string>  $rincian
     * @return Hasil
     */
    private static function hasil(array $rincian, int $nominal = 0): array
    {
        return ['terpenuhi' => $rincian === [], 'nominal' => $nominal, 'rincian' => $rincian];
    }
}
