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

    // Fase 7 — keuangan lanjutan.
    public const KAS_GATEWAY = 'kas_gateway';

    public const PIUTANG_PEGAWAI = 'piutang_pegawai';

    public const PERSEDIAAN = 'persediaan';

    public const AKUMULASI_PENYUSUTAN = 'akumulasi_penyusutan';

    public const UTANG_USAHA = 'utang_usaha';

    public const UTANG_GAJI = 'utang_gaji';

    public const TITIPAN_SANTRI = 'titipan_santri';

    public const UTANG_PAJAK = 'utang_pajak';

    public const UTANG_TABUNGAN = 'utang_tabungan';

    public const UTANG_SALDO_SANTRI = 'utang_saldo_santri';

    public const SUMBANGAN_TANPA = 'sumbangan_tanpa';

    public const SUMBANGAN_DENGAN = 'sumbangan_dengan';

    public const PENDAPATAN_BOS = 'pendapatan_bos';

    public const PENDAPATAN_KOPERASI = 'pendapatan_koperasi';

    public const BEBAN_GAJI_PENGAJAR = 'beban_gaji_pengajar';

    public const BEBAN_GAJI_TENDIK = 'beban_gaji_tendik';

    public const BEBAN_PENYUSUTAN = 'beban_penyusutan';

    public const HPP_KOPERASI = 'hpp_koperasi';

    public const BEBAN_SELISIH_PERSEDIAAN = 'beban_selisih_persediaan';

    // Tahap 12F-2 — SHU unit usaha dan saldo pegawai (D-213, D-216).
    public const UTANG_SALDO_PEGAWAI = 'utang_saldo_pegawai';

    public const SHU_CADANGAN = 'shu_cadangan';

    public const SHU_PENGEMBANGAN = 'shu_pengembangan';

    public const SHU_INSENTIF = 'shu_insentif';

    public const SHU_SOSIAL = 'shu_sosial';

    public const BEBAN_REWARD = 'beban_reward';

    public const BEBAN_OPERASIONAL_KOPERASI = 'beban_operasional_koperasi';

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
