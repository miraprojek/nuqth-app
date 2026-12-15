<?php

namespace App\Accounting;

use App\Models\Akun;
use RuntimeException;

/**
 * Peta `kode_sistem` → id akun yang dipakai posting rules. Dibuat dari DB (muat()) atau dari larik
 * (uji unit tanpa DB). Akun bertanda kode sistem berasal dari COA bawaan (CoaBawaan).
 */
final class PetaAkun
{
    public const PIUTANG_SANTRI = 'piutang_santri';

    public const KAS_TUNAI = 'kas_tunai';

    public const BANK_UTAMA = 'bank_utama';

    public const PENDAPATAN_LAIN = 'pendapatan_lain';

    public const POTONGAN_PENDAPATAN = 'potongan_pendapatan';

    public const BEBAN_BEASISWA = 'beban_beasiswa';

    public const BEBAN_SUBSIDI = 'beban_subsidi';

    public const BEBAN_SELISIH_KAS = 'beban_selisih_kas';

    public const BEBAN_ADMIN_BANK = 'beban_admin_bank';

    public const PENDAPATAN_JASA_GIRO = 'pendapatan_jasa_giro';

    public const ASET_NETO_TANPA = 'aset_neto_tanpa';

    public const ASET_NETO_DENGAN = 'aset_neto_dengan';

    /** @param  array<string, int>  $peta */
    public function __construct(private readonly array $peta) {}

    public static function muat(): self
    {
        /** @var array<string, int> $peta */
        $peta = Akun::query()->whereNotNull('kode_sistem')->pluck('id', 'kode_sistem')->map(fn ($id): int => (int) $id)->all();

        return new self($peta);
    }

    public function id(string $kode): int
    {
        return $this->peta[$kode] ?? throw new RuntimeException("Akun sistem \"{$kode}\" belum ada di bagan akun. Jalankan ProductionSeeder (COA bawaan).");
    }

    public function ada(string $kode): bool
    {
        return isset($this->peta[$kode]);
    }
}
