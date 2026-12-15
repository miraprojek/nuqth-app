<?php

namespace App\Actions\Keuangan;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\SelisihOpname;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Akun;
use App\Models\OpnameKas;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Opname (hitung fisik) kas tunai bulanan (SPEC §6.11). Selisih fisik vs buku langsung dijurnal penyesuaian
 * (kurang → beban selisih kas, lebih → pendapatan lain-lain). R2.
 *
 * Input: akun_kas_id, tanggal?, rincian?{pecahan: lembar}, saldo_fisik? (wajib bila tanpa rincian), keterangan?
 */
final class CatatOpnameKas extends Action
{
    /** Pecahan rupiah yang dihitung saat opname. */
    public const PECAHAN = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Catat opname kas';
    }

    public function permission(): string
    {
        return 'kas.opname';
    }

    public function rules(array $input): array
    {
        return [
            'akun_kas_id' => ['required', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rincian' => ['nullable', 'array'],
            'rincian.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'saldo_fisik' => ['required_without:rincian', 'nullable', 'integer', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $akun = Akun::query()->findOrFail((int) $input['akun_kas_id']);

        if (! $akun->is_kas_bank || $akun->jenis_kas !== 'tunai') {
            throw ValidationException::withMessages(['akun_kas_id' => 'Opname hanya untuk akun kas tunai.']);
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $rincian = [];

        foreach ((array) ($input['rincian'] ?? []) as $pecahan => $lembar) {
            if (in_array((int) $pecahan, self::PECAHAN, true) && (int) $lembar > 0) {
                $rincian[(string) (int) $pecahan] = (int) $lembar;
            }
        }

        $fisik = (int) ($input['saldo_fisik'] ?? 0);

        if ($rincian !== []) {
            $fisik = 0;

            foreach ($rincian as $pecahan => $lembar) {
                $fisik += (int) $pecahan * $lembar;
            }
        }

        $buku = SaldoAkun::saldo($akun, $tanggal);
        $selisih = $fisik - $buku;
        $t = Carbon::parse($tanggal);

        $opname = OpnameKas::query()->create([
            'akun_kas_id' => $akun->id, 'tanggal' => $tanggal, 'tahun' => $t->year, 'bulan' => $t->month,
            'saldo_buku' => $buku, 'saldo_fisik' => $fisik, 'selisih' => $selisih,
            'rincian' => $rincian !== [] ? $rincian : null, 'keterangan' => $input['keterangan'] ?? null,
        ]);

        $draft = SelisihOpname::entri(PetaAkun::muat(), $tanggal, $akun->id, $selisih, $opname->id);
        $jurnal = $draft !== null ? $this->poster->posting($draft) : null;

        if ($jurnal !== null) {
            $opname->forceFill(['jurnal_id' => $jurnal->id])->save();
        }

        $pesan = $selisih === 0
            ? 'Opname kas cocok dengan buku ('.Rupiah::format($fisik).').'
            : 'Opname dicatat; selisih '.Rupiah::format($selisih)." dijurnal ({$jurnal?->nomor}).";

        return ActionResult::ok(
            data: ['id' => $opname->id, 'saldo_buku' => $buku, 'saldo_fisik' => $fisik, 'selisih' => $selisih, 'jurnal' => $jurnal?->nomor],
            subject: $opname,
            before: [],
            after: ['akun' => $akun->kode, 'tanggal' => $tanggal, 'saldo_buku' => $buku, 'saldo_fisik' => $fisik, 'selisih' => $selisih],
            warnings: $selisih !== 0 ? ['Terdapat selisih kas '.Rupiah::format($selisih).'.'] : [],
            message: $pesan,
        );
    }
}
