<?php

namespace App\Accounting;

use App\Enums\StatusDokumen;
use App\Models\AsetTetap;
use App\Models\GajiPeriode;
use App\Models\Jurnal;
use App\Models\Persetujuan;
use App\Models\PinjamanPegawai;
use App\Models\Utang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Persetujuan transaksi besar untuk subjek Fase 7 (D-087): dokumen menunggu dengan status `menunggu_persetujuan`,
 * jurnal baru diposting setelah disetujui pejabat lain; ditolak → status `ditolak`, tanpa jurnal.
 */
final class PersetujuanLanjutan
{
    /** @var array<string, class-string<Model>> */
    public const SUBJEK = [
        'gaji_periode' => GajiPeriode::class,
        'utang' => Utang::class,
        'pinjaman_pegawai' => PinjamanPegawai::class,
        'aset_tetap' => AsetTetap::class,
    ];

    public function __construct(
        private readonly Penggajian $gaji,
        private readonly UtangUsaha $utang,
        private readonly PinjamanLayanan $pinjaman,
        private readonly AsetLayanan $aset,
    ) {}

    public static function dikenal(string $tipe): bool
    {
        return isset(self::SUBJEK[$tipe]);
    }

    /**
     * @return list<string> nomor jurnal
     *
     * @throws ValidationException
     */
    public function posting(Persetujuan $p): array
    {
        $m = $this->muat($p);

        $hasil = match (true) {
            $m instanceof GajiPeriode => $this->gaji->posting($m, Carbon::today()->toDateString()),
            $m instanceof Utang => $this->utang->posting($m),
            $m instanceof PinjamanPegawai => $this->pinjaman->cairkan($m),
            $m instanceof AsetTetap => $this->aset->posting($m),
            default => throw ValidationException::withMessages(['id' => 'Subjek tidak dikenal.']),
        };

        $nomor = Jurnal::query()->whereKey($hasil->getAttribute('jurnal_id'))->value('nomor');

        return $nomor === null ? [] : [(string) $nomor];
    }

    public function tolak(Persetujuan $p): void
    {
        $m = self::SUBJEK[$p->subjek_type]::query()->withoutGlobalScopes()->find($p->subjek_id);

        if ($m !== null && $m->getAttribute('status') === StatusDokumen::MenungguPersetujuan) {
            $m->forceFill(['status' => StatusDokumen::Ditolak])->save();
        }
    }

    /**
     * @throws ValidationException
     */
    private function muat(Persetujuan $p): Model
    {
        $m = self::SUBJEK[$p->subjek_type]::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($p->subjek_id);

        if ($m->getAttribute('status') !== StatusDokumen::MenungguPersetujuan) {
            throw ValidationException::withMessages(['id' => 'Transaksi tidak lagi menunggu persetujuan.']);
        }

        return $m;
    }
}
