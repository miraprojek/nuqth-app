<?php

namespace App\Accounting;

use App\Accounting\PostingRules\TagihanTerbit;
use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksi;
use App\Enums\SumberJurnal;
use App\Models\Jurnal;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\TagihanPotongan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pembatalan (void) transaksi terposting (SPEC §9 butir 2): tidak ada edit/hapus, yang ada jurnal pembalik.
 * Diperiksa saat diajukan (AjukanPembatalan) dan dilaksanakan setelah disetujui user lain (PutuskanPersetujuan).
 */
final class Pembatalan
{
    public const PEMBAYARAN = 'pembayaran';

    public const TAGIHAN = 'tagihan';

    public const POTONGAN = 'tagihan_potongan';

    public const KAS = 'kas_transaksi';

    public const JURNAL = 'jurnal';

    public const SUBJEK = [self::PEMBAYARAN, self::TAGIHAN, self::POTONGAN, self::KAS, self::JURNAL];

    /** Jurnal yang boleh dibatalkan langsung (selainnya lewat subjeknya agar subledger tetap cocok). */
    private const SUMBER_JURNAL_LANGSUNG = [SumberJurnal::Manual, SumberJurnal::SaldoAwal, SumberJurnal::Opname, SumberJurnal::Rekonsiliasi];

    public function __construct(private readonly JurnalPoster $poster, private readonly PembatalanLanjutan $lanjutan) {}

    /**
     * Semua jenis subjek yang dapat dibatalkan (Fase 6 + Fase 7).
     *
     * @return list<string>
     */
    public static function semuaSubjek(): array
    {
        return [...self::SUBJEK, ...array_keys(PembatalanLanjutan::SUBJEK)];
    }

    public function muat(string $tipe, int $id): Model
    {
        if (PembatalanLanjutan::dikenal($tipe)) {
            return $this->lanjutan->muat($tipe, $id);
        }

        return match ($tipe) {
            self::PEMBAYARAN => Pembayaran::query()->withoutGlobalScopes(['unit'])->findOrFail($id),
            self::TAGIHAN => Tagihan::query()->withoutGlobalScopes(['unit'])->findOrFail($id),
            self::POTONGAN => TagihanPotongan::query()->withoutGlobalScopes(['unit'])->findOrFail($id),
            self::KAS => KasTransaksi::query()->withoutGlobalScopes(['unit'])->findOrFail($id),
            self::JURNAL => Jurnal::query()->withoutGlobalScopes(['unit'])->findOrFail($id),
            default => throw ValidationException::withMessages(['subjek_type' => 'Jenis transaksi tidak dikenal.']),
        };
    }

    /**
     * Ringkasan dampak & pemeriksaan kelayakan. Melempar ValidationException bila tidak dapat dibatalkan.
     *
     * @return array{ringkasan: string, nominal: int, unit_id: int|null, dampak: list<string>}
     *
     * @throws ValidationException
     */
    public function periksa(string $tipe, Model $m): array
    {
        if (PembatalanLanjutan::dikenal($tipe)) {
            return $this->lanjutan->periksa($tipe, $m);
        }

        $tolak = fn (string $pesan) => throw ValidationException::withMessages(['subjek_id' => $pesan]);

        if ($m instanceof Pembayaran) {
            if ($m->status !== Pembayaran::DITERIMA || $m->jurnal_id === null) {
                $tolak("Pembayaran {$m->nomor} sudah dibatalkan.");
            }

            Titipan::periksaBatal($m);
            $dampak = ['Jurnal pembayaran dibalik ('.($m->metode->value === 'titipan' ? 'saldo titipan kembali ' : 'kas/bank berkurang ').Rupiah::format($m->jumlah_diterima).').'];

            if ($m->titipan > 0) {
                $dampak[] = 'Saldo titipan dari kelebihan bayar ('.Rupiah::format($m->titipan).') ikut dibatalkan.';
            }

            foreach ($m->alokasi()->with('tagihan')->get() as $a) {
                $dampak[] = "Tagihan {$a->tagihan->nomor} kembali terutang ".Rupiah::format($a->jumlah).'.';
            }

            return ['ringkasan' => "Batalkan pembayaran {$m->nomor} — {$m->santri->nama}", 'nominal' => $m->jumlah_diterima, 'unit_id' => $m->unit_id, 'dampak' => $dampak];
        }

        if ($m instanceof Tagihan) {
            if ($m->status === StatusTagihan::Batal) {
                $tolak("Tagihan {$m->nomor} sudah dibatalkan.");
            }

            if ($m->terbayar > 0) {
                $tolak("Tagihan {$m->nomor} sudah dibayar ".Rupiah::format($m->terbayar).'. Batalkan pembayarannya terlebih dahulu.');
            }

            $dampak = ['Piutang & pendapatan berkurang '.Rupiah::format($m->jumlah).' (jurnal pembalik).'];
            $potongan = TagihanPotongan::query()->withoutGlobalScopes(['unit'])->where('tagihan_id', $m->id)->where('status', 'aktif')->get();

            foreach ($potongan as $p) {
                $dampak[] = "Potongan {$p->jenis->getLabel()} ".Rupiah::format($p->jumlah).' ikut dibatalkan.';
            }

            $dampak[] = 'Tagihan dapat diterbitkan ulang untuk periode yang sama.';

            return ['ringkasan' => "Batalkan tagihan {$m->nomor} — {$m->judul()}", 'nominal' => $m->jumlah, 'unit_id' => $m->unit_id, 'dampak' => $dampak];
        }

        if ($m instanceof TagihanPotongan) {
            if ($m->status !== 'aktif' || $m->jurnal_id === null) {
                $tolak('Potongan sudah dibatalkan.');
            }

            return [
                'ringkasan' => "Batalkan {$m->jenis->getLabel()} pada tagihan {$m->tagihan->nomor}",
                'nominal' => $m->jumlah, 'unit_id' => $m->unit_id,
                'dampak' => ['Sisa tagihan bertambah '.Rupiah::format($m->jumlah).'.', 'Jurnal potongan dibalik.'],
            ];
        }

        if ($m instanceof KasTransaksi) {
            if ($m->status !== StatusTransaksi::Posted || $m->jurnal_id === null) {
                $tolak("Transaksi {$m->nomor} tidak berstatus terposting.");
            }

            return ['ringkasan' => "Batalkan {$m->jenis->getLabel()} {$m->nomor} — {$m->keterangan}", 'nominal' => $m->jumlah, 'unit_id' => $m->unit_id, 'dampak' => ['Jurnal kas dibalik '.Rupiah::format($m->jumlah).'.']];
        }

        if ($m instanceof Jurnal) {
            if ($m->isVoid() || $m->void_of_id !== null) {
                $tolak("Jurnal {$m->nomor} sudah dibatalkan atau merupakan jurnal pembalik.");
            }

            if (! in_array($m->sumber, self::SUMBER_JURNAL_LANGSUNG, true)) {
                $tolak("Jurnal {$m->sumber->getLabel()} dibatalkan melalui transaksi asalnya (tagihan/pembayaran/kas).");
            }

            return ['ringkasan' => "Batalkan jurnal {$m->nomor} — {$m->keterangan}", 'nominal' => $m->total, 'unit_id' => $m->unit_id, 'dampak' => ['Seluruh baris jurnal dibalik '.Rupiah::format($m->total).'.']];
        }

        throw ValidationException::withMessages(['subjek_type' => 'Jenis transaksi tidak dikenal.']);
    }

    /**
     * Laksanakan pembatalan (setelah disetujui). Mengembalikan nomor jurnal pembalik.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function laksanakan(string $tipe, int $id, string $alasan): array
    {
        if (PembatalanLanjutan::dikenal($tipe)) {
            return $this->lanjutan->laksanakan($tipe, $id, $alasan);
        }

        $m = $this->muat($tipe, $id);
        $m->newQuery()->withoutGlobalScopes()->whereKey($m->getKey())->lockForUpdate()->first();
        $m->refresh();
        $this->periksa($tipe, $m);

        $nomor = [];

        if ($m instanceof Pembayaran) {
            $nomor[] = $this->poster->balik($this->jurnal((int) $m->jurnal_id), $alasan)->nomor;
            $m->forceFill(['status' => Pembayaran::BATAL])->save();
            Titipan::batalkanUntuk($m);

            foreach ($m->alokasi()->pluck('tagihan_id') as $tagihanId) {
                Subledger::hitungUlang((int) $tagihanId);
            }
        } elseif ($m instanceof Tagihan) {
            foreach (TagihanPotongan::query()->withoutGlobalScopes(['unit'])->where('tagihan_id', $m->id)->where('status', 'aktif')->get() as $p) {
                $nomor[] = $this->poster->balik($this->jurnal((int) $p->jurnal_id), $alasan)->nomor;
                $p->forceFill(['status' => 'batal'])->save();
            }

            // Tagihan massal berbagi satu jurnal agregat: dibalik sebagian (hanya nilai tagihan ini).
            $tanggal = $this->poster->periodeTerbuka($m->tanggal->toDateString()) ? $m->tanggal->toDateString() : Carbon::today()->toDateString();
            $terbit = TagihanTerbit::entri(PetaAkun::muat(), $tanggal, $m->unit_id, $m->judul(), [
                ['jumlah' => $m->jumlah, 'akun_pendapatan_id' => $m->jenis->akun_pendapatan_id, 'dana' => $m->dana],
            ], self::TAGIHAN, $m->id, $m->santri_id);

            $pembalik = new DraftJurnal(
                tanggal: $tanggal,
                keterangan: "Pembatalan tagihan {$m->nomor}: {$alasan}",
                sumber: SumberJurnal::Pembatalan,
                baris: array_map(fn (BarisJurnal $b): BarisJurnal => $b->dibalik(), $terbit->baris),
                unitId: $m->unit_id,
                sumberType: self::TAGIHAN,
                sumberId: $m->id,
            );
            $nomor[] = $this->poster->posting($pembalik)->nomor;
            $m->forceFill(['status' => StatusTagihan::Batal])->save();
            Subledger::hitungUlang($m->id);
        } elseif ($m instanceof TagihanPotongan) {
            $nomor[] = $this->poster->balik($this->jurnal((int) $m->jurnal_id), $alasan)->nomor;
            $m->forceFill(['status' => 'batal'])->save();
            Subledger::hitungUlang($m->tagihan_id);
        } elseif ($m instanceof KasTransaksi) {
            $nomor[] = $this->poster->balik($this->jurnal((int) $m->jurnal_id), $alasan)->nomor;
            $m->forceFill(['status' => StatusTransaksi::Batal])->save();
        } elseif ($m instanceof Jurnal) {
            $nomor[] = $this->poster->balik($m, $alasan)->nomor;
        }

        return $nomor;
    }

    private function jurnal(int $id): Jurnal
    {
        return Jurnal::query()->withoutGlobalScopes(['unit'])->findOrFail($id);
    }
}
