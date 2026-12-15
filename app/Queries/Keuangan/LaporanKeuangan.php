<?php

namespace App\Queries\Keuangan;

use App\Enums\Dana;
use App\Enums\JenisPersetujuan;
use App\Enums\SumberJurnal;
use App\Enums\TipeAkun;
use App\Models\Akun;
use App\Models\Jurnal;
use App\Models\Persetujuan;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan keuangan entitas nonlaba ISAK 35 (SPEC §6.11) dihitung dari `jurnal_baris`, dapat difilter per unit & dana.
 *
 * Konvensi: jurnal `saldo_awal` diperlakukan sebagai saldo pembuka; jurnal `penutupan` tidak masuk laporan
 * penghasilan (hanya memindahkan saldo nominal ke aset neto).
 */
final class LaporanKeuangan
{
    /** @var Collection<int, Akun>|null */
    private ?Collection $akun = null;

    public function __construct(private readonly FilterLaporan $f) {}

    public static function untuk(FilterLaporan $filter): self
    {
        return new self($filter);
    }

    public function filter(): FilterLaporan
    {
        return $this->f;
    }

    /**
     * Laporan Posisi Keuangan per tanggal `sampai`.
     *
     * @return array{aset: array{kelompok: list<array{nama: string, akun: list<array{kode: string, nama: string, saldo: int}>, total: int}>, total: int}, liabilitas: array{kelompok: list<array{nama: string, akun: list<array{kode: string, nama: string, saldo: int}>, total: int}>, total: int}, aset_neto: array{tanpa: int, dengan: int, total: int}, total_liabilitas_aset_neto: int, seimbang: bool}
     */
    public function posisiKeuangan(): array
    {
        $mutasi = $this->mutasiPerAkunDana(null, $this->f->sampai);
        $aset = $this->kelompokkan($mutasi, TipeAkun::Aset);
        $liabilitas = $this->kelompokkan($mutasi, TipeAkun::Liabilitas);
        $neto = $this->asetNetoDari($mutasi);
        $totalLan = $liabilitas['total'] + $neto['total'];

        return [
            'aset' => $aset,
            'liabilitas' => $liabilitas,
            'aset_neto' => $neto,
            'total_liabilitas_aset_neto' => $totalLan,
            'seimbang' => $aset['total'] === $totalLan,
        ];
    }

    /**
     * Laporan Penghasilan Komprehensif periode dari–sampai, dipisah per dana.
     *
     * @return array{dana: array<string, array{label: string, pendapatan: list<array{kode: string, nama: string, nilai: int}>, beban: list<array{kode: string, nama: string, nilai: int}>, total_pendapatan: int, total_beban: int, surplus: int}>, total_pendapatan: int, total_beban: int, surplus: int}
     */
    public function penghasilanKomprehensif(): array
    {
        $mutasi = $this->mutasiPerAkunDana($this->f->dari, $this->f->sampai, [SumberJurnal::Penutupan, SumberJurnal::SaldoAwal]);
        $hasil = [];

        foreach ($this->danaDilaporkan() as $dana) {
            $pendapatan = [];
            $beban = [];

            foreach ($mutasi as $m) {
                if ($m['dana'] !== $dana->value) {
                    continue;
                }

                $a = $this->akun()->get($m['akun_id']);

                if ($a?->tipe === TipeAkun::Pendapatan) {
                    $pendapatan[] = ['kode' => $a->kode, 'nama' => $a->nama, 'nilai' => $m['kredit'] - $m['debit']];
                } elseif ($a?->tipe === TipeAkun::Beban) {
                    $beban[] = ['kode' => $a->kode, 'nama' => $a->nama, 'nilai' => $m['debit'] - $m['kredit']];
                }
            }

            usort($pendapatan, fn (array $x, array $y): int => strcmp($x['kode'], $y['kode']));
            usort($beban, fn (array $x, array $y): int => strcmp($x['kode'], $y['kode']));
            $tp = (int) array_sum(array_column($pendapatan, 'nilai'));
            $tb = (int) array_sum(array_column($beban, 'nilai'));

            $hasil[$dana->value] = [
                'label' => $dana->getLabel(), 'pendapatan' => $pendapatan, 'beban' => $beban,
                'total_pendapatan' => $tp, 'total_beban' => $tb, 'surplus' => $tp - $tb,
            ];
        }

        return [
            'dana' => $hasil,
            'total_pendapatan' => (int) array_sum(array_column($hasil, 'total_pendapatan')),
            'total_beban' => (int) array_sum(array_column($hasil, 'total_beban')),
            'surplus' => (int) array_sum(array_column($hasil, 'surplus')),
        ];
    }

    /**
     * Laporan Perubahan Aset Neto per dana: saldo awal + surplus + penyesuaian langsung = saldo akhir.
     *
     * @return array{dana: array<string, array{label: string, awal: int, surplus: int, penyesuaian: int, akhir: int}>, awal: int, surplus: int, penyesuaian: int, akhir: int, cocok_posisi: bool}
     */
    public function perubahanAsetNeto(): array
    {
        $sebelum = $this->asetNetoPerDana($this->mutasiPerAkunDana(null, $this->f->sebelumDari()));
        $pembuka = $this->asetNetoPerDana($this->mutasiPerAkunDana($this->f->dari, $this->f->sampai, hanya: [SumberJurnal::SaldoAwal]));
        $operasi = $this->penghasilanKomprehensif();
        $langsung = $this->asetNetoPerDana(
            $this->mutasiPerAkunDana($this->f->dari, $this->f->sampai, [SumberJurnal::Penutupan, SumberJurnal::SaldoAwal]),
            hanyaEkuitas: true,
        );

        $hasil = [];

        foreach ($this->danaDilaporkan() as $dana) {
            $awal = ($sebelum[$dana->value] ?? 0) + ($pembuka[$dana->value] ?? 0);
            $surplus = $operasi['dana'][$dana->value]['surplus'] ?? 0;
            $penyesuaian = $langsung[$dana->value] ?? 0;
            $hasil[$dana->value] = ['label' => $dana->getLabel(), 'awal' => $awal, 'surplus' => $surplus, 'penyesuaian' => $penyesuaian, 'akhir' => $awal + $surplus + $penyesuaian];
        }

        $akhir = (int) array_sum(array_column($hasil, 'akhir'));

        return [
            'dana' => $hasil,
            'awal' => (int) array_sum(array_column($hasil, 'awal')),
            'surplus' => (int) array_sum(array_column($hasil, 'surplus')),
            'penyesuaian' => (int) array_sum(array_column($hasil, 'penyesuaian')),
            'akhir' => $akhir,
            'cocok_posisi' => $akhir === $this->posisiKeuangan()['aset_neto']['total'],
        ];
    }

    /**
     * Laporan Arus Kas metode langsung: setiap jurnal yang menyentuh kas/bank, lawan barisnya
     * dikelompokkan menurut `kelompok_arus_kas` akun lawan (operasi/investasi/pendanaan).
     *
     * @return array{kelompok: array<string, array{label: string, baris: list<array{nama: string, nilai: int}>, total: int}>, kenaikan: int, kas_awal: int, kas_akhir: int, cocok: bool}
     */
    public function arusKas(): array
    {
        $kasIds = $this->akun()->filter(fn (Akun $a): bool => $a->is_kas_bank)->keys()->all();
        $kasAwal = $this->saldoKas($kasIds, null, $this->f->sebelumDari()) + $this->saldoKas($kasIds, $this->f->dari, $this->f->sampai, [SumberJurnal::SaldoAwal]);
        $kasAkhir = $this->saldoKas($kasIds, null, $this->f->sampai);

        $jurnalKas = $this->baris($this->f->dari, $this->f->sampai)
            ->where('j.sumber', '<>', SumberJurnal::SaldoAwal->value)
            ->whereIn('jb.akun_id', $kasIds === [] ? [0] : $kasIds)
            ->distinct()->pluck('jb.jurnal_id');

        $lawan = $this->baris($this->f->dari, $this->f->sampai)
            ->whereIn('jb.jurnal_id', $jurnalKas->all() === [] ? [0] : $jurnalKas->all())
            ->whereNotIn('jb.akun_id', $kasIds === [] ? [0] : $kasIds)
            ->groupBy('jb.akun_id')
            ->selectRaw('jb.akun_id, SUM(jb.kredit) - SUM(jb.debit) AS nilai')
            ->get();

        $label = ['operasi' => 'Arus kas dari aktivitas operasi', 'investasi' => 'Arus kas dari aktivitas investasi', 'pendanaan' => 'Arus kas dari aktivitas pendanaan'];
        $kelompok = array_map(fn (string $l): array => ['label' => $l, 'baris' => [], 'total' => 0], $label);

        foreach ($lawan as $r) {
            $nilai = (int) $r->nilai;

            if ($nilai === 0) {
                continue;
            }

            $a = $this->akun()->get((int) $r->akun_id);
            $k = $a->kelompok_arus_kas ?? 'operasi';
            $k = isset($kelompok[$k]) ? $k : 'operasi';
            $kelompok[$k]['baris'][] = ['nama' => ($nilai > 0 ? 'Penerimaan — ' : 'Pembayaran — ').($a->nama ?? 'Akun'), 'nilai' => $nilai];
            $kelompok[$k]['total'] += $nilai;
        }

        $kenaikan = (int) array_sum(array_column($kelompok, 'total'));

        return ['kelompok' => $kelompok, 'kenaikan' => $kenaikan, 'kas_awal' => $kasAwal, 'kas_akhir' => $kasAkhir, 'cocok' => $kasAwal + $kenaikan === $kasAkhir];
    }

    /**
     * Neraca saldo per tanggal `sampai` (seluruh mutasi sejak awal).
     *
     * @return array{baris: list<array{kode: string, nama: string, tipe: string, debit: int, kredit: int, saldo_debit: int, saldo_kredit: int}>, total_debit: int, total_kredit: int, total_saldo_debit: int, total_saldo_kredit: int, seimbang: bool}
     */
    public function neracaSaldo(): array
    {
        $perAkun = [];

        foreach ($this->mutasiPerAkunDana(null, $this->f->sampai) as $m) {
            $perAkun[$m['akun_id']] ??= ['debit' => 0, 'kredit' => 0];
            $perAkun[$m['akun_id']]['debit'] += $m['debit'];
            $perAkun[$m['akun_id']]['kredit'] += $m['kredit'];
        }

        $baris = [];

        foreach ($perAkun as $akunId => $m) {
            $a = $this->akun()->get($akunId);
            $bersih = $m['debit'] - $m['kredit'];
            $baris[] = [
                'kode' => $a->kode ?? '?', 'nama' => $a->nama ?? '?', 'tipe' => $a?->tipe->getLabel() ?? '-',
                'debit' => $m['debit'], 'kredit' => $m['kredit'],
                'saldo_debit' => max(0, $bersih), 'saldo_kredit' => max(0, -$bersih),
            ];
        }

        usort($baris, fn (array $x, array $y): int => strcmp($x['kode'], $y['kode']));
        $td = (int) array_sum(array_column($baris, 'debit'));
        $tk = (int) array_sum(array_column($baris, 'kredit'));
        $tsd = (int) array_sum(array_column($baris, 'saldo_debit'));
        $tsk = (int) array_sum(array_column($baris, 'saldo_kredit'));

        return ['baris' => $baris, 'total_debit' => $td, 'total_kredit' => $tk, 'total_saldo_debit' => $tsd, 'total_saldo_kredit' => $tsk, 'seimbang' => $td === $tk && $tsd === $tsk];
    }

    /**
     * Data Catatan atas Laporan Keuangan (CALK).
     *
     * @return array{kas_bank: list<array{kode: string, nama: string, saldo: int}>, piutang_buku: int, umur_piutang: array<string, int>, pendapatan: list<array{kode: string, nama: string, nilai: int}>, aset_neto: array{tanpa: int, dengan: int, total: int}, jumlah_jurnal: int, jumlah_void: int}
     */
    public function calk(): array
    {
        $mutasi = $this->mutasiPerAkunDana(null, $this->f->sampai);
        $kasBank = [];
        $piutang = 0;

        foreach ($this->akun() as $a) {
            $bersih = 0;

            foreach ($mutasi as $m) {
                if ($m['akun_id'] === $a->id) {
                    $bersih += $m['debit'] - $m['kredit'];
                }
            }

            if ($a->is_kas_bank) {
                $kasBank[] = ['kode' => $a->kode, 'nama' => $a->nama, 'saldo' => $bersih];
            }

            if ($a->kode_sistem === 'piutang_santri') {
                $piutang = $bersih;
            }
        }

        $pendapatan = [];

        foreach ($this->penghasilanKomprehensif()['dana'] as $d) {
            foreach ($d['pendapatan'] as $p) {
                $pendapatan[$p['kode']] = ['kode' => $p['kode'], 'nama' => $p['nama'], 'nilai' => ($pendapatan[$p['kode']]['nilai'] ?? 0) + $p['nilai']];
            }
        }

        ksort($pendapatan);
        $jurnal = $this->jurnalQuery()->whereBetween('tanggal', [$this->f->dari, $this->f->sampai]);

        return [
            'kas_bank' => $kasBank,
            'piutang_buku' => $piutang,
            'umur_piutang' => UmurPiutang::hitung($this->f->sampai, $this->f->unitId, $this->f->dana?->value)['kelompok'],
            'pendapatan' => array_values($pendapatan),
            'aset_neto' => $this->asetNetoDari($mutasi),
            'jumlah_jurnal' => (clone $jurnal)->count(),
            'jumlah_void' => (clone $jurnal)->where('status', 'void')->count(),
        ];
    }

    /**
     * Riwayat pembatalan (jurnal pembalik) pada periode, beserta pengaju & pemutusnya.
     *
     * @return list<array{tanggal: string, nomor: string, asal: string|null, keterangan: string, nominal: int, diajukan: string|null, disetujui: string|null}>
     */
    public function riwayatPembatalan(): array
    {
        $pembalik = Jurnal::query()->withoutGlobalScopes(['unit'])
            ->with('asal:id,nomor,sumber_type,sumber_id')
            ->where('sumber', SumberJurnal::Pembatalan)
            ->whereBetween('tanggal', [$this->f->dari, $this->f->sampai])
            ->when($this->f->unitId !== null, fn ($q) => $q->where('unit_id', $this->f->unitId))
            ->orderBy('tanggal')->orderBy('id')
            ->get();

        $persetujuan = Persetujuan::query()->with(['pengaju:id,name', 'pemutus:id,name'])
            ->where('jenis', JenisPersetujuan::Pembatalan)->where('status', 'disetujui')
            ->get()
            ->keyBy(fn (Persetujuan $p): string => $p->subjek_type.'#'.$p->subjek_id);

        return $pembalik->map(function (Jurnal $j) use ($persetujuan): array {
            $p = $persetujuan->get($j->sumber_type.'#'.$j->sumber_id) ?? ($j->asal !== null ? $persetujuan->get('jurnal#'.$j->asal->id) : null);

            return [
                'tanggal' => $j->tanggal->toDateString(),
                'nomor' => $j->nomor,
                'asal' => $j->asal?->nomor,
                'keterangan' => $j->keterangan,
                'nominal' => $j->total,
                'diajukan' => $p?->pengaju?->name,
                'disetujui' => $p?->pemutus?->name,
            ];
        })->values()->all();
    }

    // ---------------------------------------------------------------- internal

    /** @return Collection<int, Akun> */
    private function akun(): Collection
    {
        return $this->akun ??= Akun::query()->withTrashed()->with('induk:id,kode,nama')->orderBy('kode')->get()->keyBy('id');
    }

    /** @return list<Dana> */
    private function danaDilaporkan(): array
    {
        return $this->f->dana !== null ? [$this->f->dana] : Dana::cases();
    }

    /** @return EloquentBuilder<Jurnal> */
    private function jurnalQuery(): EloquentBuilder
    {
        return Jurnal::query()->withoutGlobalScopes(['unit'])->when($this->f->unitId !== null, fn ($q) => $q->where('unit_id', $this->f->unitId));
    }

    private function baris(?string $dari, ?string $sampai): Builder
    {
        return SaldoAkun::baris($dari, $sampai, $this->f->unitId, $this->f->dana?->value);
    }

    /**
     * @param  list<SumberJurnal>  $kecuali
     * @param  list<SumberJurnal>  $hanya
     * @return list<array{akun_id: int, dana: string, debit: int, kredit: int}>
     */
    private function mutasiPerAkunDana(?string $dari, ?string $sampai, array $kecuali = [], array $hanya = []): array
    {
        return $this->baris($dari, $sampai)
            ->when($kecuali !== [], fn (Builder $q) => $q->whereNotIn('j.sumber', array_map(fn (SumberJurnal $s): string => $s->value, $kecuali)))
            ->when($hanya !== [], fn (Builder $q) => $q->whereIn('j.sumber', array_map(fn (SumberJurnal $s): string => $s->value, $hanya)))
            ->groupBy('jb.akun_id', 'jb.dana')
            ->selectRaw('jb.akun_id, jb.dana, SUM(jb.debit) AS d, SUM(jb.kredit) AS k')
            ->get()
            ->map(fn ($r): array => ['akun_id' => (int) $r->akun_id, 'dana' => (string) $r->dana, 'debit' => (int) $r->d, 'kredit' => (int) $r->k])
            ->values()->all();
    }

    /**
     * @param  list<array{akun_id: int, dana: string, debit: int, kredit: int}>  $mutasi
     * @return array{kelompok: list<array{nama: string, akun: list<array{kode: string, nama: string, saldo: int}>, total: int}>, total: int}
     */
    private function kelompokkan(array $mutasi, TipeAkun $tipe): array
    {
        $saldo = [];

        foreach ($mutasi as $m) {
            $a = $this->akun()->get($m['akun_id']);

            if ($a?->tipe === $tipe) {
                // Aset disajikan bersaldo debit, liabilitas bersaldo kredit (akun kontra tampil negatif).
                $saldo[$a->id] = ($saldo[$a->id] ?? 0) + ($tipe === TipeAkun::Aset ? $m['debit'] - $m['kredit'] : $m['kredit'] - $m['debit']);
            }
        }

        $kelompok = [];

        foreach ($saldo as $akunId => $nilai) {
            if ($nilai === 0) {
                continue;
            }

            $a = $this->akun()->get($akunId);
            $induk = $a?->induk;
            $kunci = $induk->kode ?? '0';
            $kelompok[$kunci] ??= ['nama' => $induk->nama ?? $tipe->getLabel(), 'akun' => [], 'total' => 0];
            $kelompok[$kunci]['akun'][] = ['kode' => $a->kode ?? '?', 'nama' => $a->nama ?? '?', 'saldo' => $nilai];
            $kelompok[$kunci]['total'] += $nilai;
        }

        ksort($kelompok);

        foreach ($kelompok as &$k) {
            usort($k['akun'], fn (array $x, array $y): int => strcmp($x['kode'], $y['kode']));
        }

        unset($k);

        return ['kelompok' => array_values($kelompok), 'total' => (int) array_sum(array_column($kelompok, 'total'))];
    }

    /**
     * Aset neto per dana = Σ (kredit − debit) akun aset neto + pendapatan − beban.
     *
     * @param  list<array{akun_id: int, dana: string, debit: int, kredit: int}>  $mutasi
     * @return array<string, int>
     */
    private function asetNetoPerDana(array $mutasi, bool $hanyaEkuitas = false): array
    {
        $hasil = [];

        foreach ($mutasi as $m) {
            $tipe = $this->akun()->get($m['akun_id'])?->tipe;

            if ($tipe === null || ! ($tipe->isAsetNeto() || (! $hanyaEkuitas && $tipe->isNominal()))) {
                continue;
            }

            $hasil[$m['dana']] = ($hasil[$m['dana']] ?? 0) + $m['kredit'] - $m['debit'];
        }

        return $hasil;
    }

    /**
     * @param  list<array{akun_id: int, dana: string, debit: int, kredit: int}>  $mutasi
     * @return array{tanpa: int, dengan: int, total: int}
     */
    private function asetNetoDari(array $mutasi): array
    {
        $per = $this->asetNetoPerDana($mutasi);
        $tanpa = $per[Dana::TanpaPembatasan->value] ?? 0;
        $dengan = $per[Dana::DenganPembatasan->value] ?? 0;

        return ['tanpa' => $tanpa, 'dengan' => $dengan, 'total' => $tanpa + $dengan];
    }

    /**
     * @param  list<int>  $kasIds
     * @param  list<SumberJurnal>  $hanya
     */
    private function saldoKas(array $kasIds, ?string $dari, string $sampai, array $hanya = []): int
    {
        if ($kasIds === []) {
            return 0;
        }

        $r = $this->baris($dari, $sampai)
            ->whereIn('jb.akun_id', $kasIds)
            ->when($hanya !== [], fn (Builder $q) => $q->whereIn('j.sumber', array_map(fn (SumberJurnal $s): string => $s->value, $hanya)))
            ->selectRaw('COALESCE(SUM(jb.debit), 0) - COALESCE(SUM(jb.kredit), 0) AS saldo')
            ->first();

        return (int) ($r->saldo ?? 0);
    }
}
