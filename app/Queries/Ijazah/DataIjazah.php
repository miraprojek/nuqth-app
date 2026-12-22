<?php

namespace App\Queries\Ijazah;

use App\Enums\JenisKelamin;
use App\Enums\TipeRombel;
use App\Models\PengaturanIjazah;
use App\Models\Santri;
use App\Models\Unit;
use App\Queries\Rapor\DataRaporPondok;
use App\Queries\Transkrip\DataTranskrip;
use App\Support\Bahasa\AngkaArab;
use App\Support\Bahasa\SkalaPredikat;
use App\Support\Ijazah\OrnamenIjazah;
use App\Support\Ijazah\RedaksiIjazah;
use App\Support\Waktu\Hijriah;
use Carbon\CarbonInterface;

/** Isi cetak ijazah pondok (Tahap 12D-2): teks Arab siap pakai menurut jenis kelamin. Hanya membaca data. */
final class DataIjazah
{
    public function __construct(private readonly DataTranskrip $transkrip) {}

    /**
     * @param  array{nama_ayah?: string|null, tempat_lahir?: string|null}  $arab
     * @return array<string, mixed>
     */
    public function untuk(Santri $santri, Unit $unit, PengaturanIjazah $p, array $arab, CarbonInterface $lulus, CarbonInterface $terbit): array
    {
        $t = $this->transkrip->untuk($santri, $unit, TipeRombel::PondokTmi, $lulus);
        $rata = isset($t['rata']) ? (float) $t['rata'] : null;

        return self::isi($unit, $p, [
            'jk' => $santri->jk, 'nama' => (string) $santri->nama_arab, 'nama_ayah' => (string) ($arab['nama_ayah'] ?? ''),
            'qaid' => $santri->nis, 'tempat_lahir' => (string) ($arab['tempat_lahir'] ?? ''), 'tanggal_lahir' => $santri->tanggal_lahir,
            'rata' => $rata, 'predikat' => (string) ($t['predikat']['ar'] ?? ''),
        ], $lulus, $terbit);
    }

    /**
     * Data rekaan untuk pratinjau tata letak; tidak pernah diterbitkan.
     *
     * @return array<string, mixed>
     */
    public function contoh(Unit $unit, PengaturanIjazah $p, JenisKelamin $jk): array
    {
        $putri = $jk === JenisKelamin::P;

        return self::isi($unit, $p, [
            'jk' => $jk, 'nama' => $putri ? 'فاطمة الزهراء' : 'أحمد فوزان', 'nama_ayah' => 'عبد الله', 'qaid' => '1213070', 'tempat_lahir' => 'بونوروغو',
            'tanggal_lahir' => now()->subYears(18), 'rata' => 86.0, 'predikat' => (string) (SkalaPredikat::untuk(86.0)['ar'] ?? ''),
        ], now(), now());
    }

    /**
     * Kelengkapan lembaga yang wajib ada sebelum ijazah resmi terbit.
     *
     * @return list<string>
     */
    public static function kurangLembaga(PengaturanIjazah $p): array
    {
        return array_keys(array_filter([
            'ornamen resmi lembaga (ornamen contoh tidak boleh dipakai)' => ! OrnamenIjazah::resmi($p),
            'nomor SK' => blank($p->nomor_sk),
            'nama pondok berbahasa Arab' => blank($p->nama_arab) && blank(pengaturan('pondok.nama_arab')),
            'kota penerbitan berbahasa Arab' => blank($p->kota_arab),
            'kode Serial No' => blank($p->kode_serial),
            'nama pimpinan pondok' => blank($p->direktur_nama),
            'nama kepala madrasah' => blank($p->kepala_nama),
        ]));
    }

    /** `PPTDA/04/RG/1805006` = kode lembaga / tahun, bulan, urutan tahun itu. */
    public static function serial(PengaturanIjazah $p, CarbonInterface $lulus, int $urut): string
    {
        return $p->kode_serial.'/'.$lulus->format('ym').sprintf('%03d', $urut);
    }

    /**
     * @param  array{jk: JenisKelamin, nama: string, nama_ayah: string, qaid: string|null, tempat_lahir: string, tanggal_lahir: CarbonInterface|null, rata: float|null, predikat: string}  $s
     * @return array<string, mixed>
     */
    private static function isi(Unit $unit, PengaturanIjazah $p, array $s, CarbonInterface $lulus, CarbonInterface $terbit): array
    {
        $identitas = $unit->identitas ?? [];
        $hasil = $s['rata'] === null ? null : round($p->skala_hasil === 100 ? $s['rata'] : $s['rata'] / 10, 1);

        return [
            'jk' => $s['jk']->value,
            'nomor_sk' => $p->nomor_sk,
            'program_arab' => RedaksiIjazah::PROGRAM_ARAB,
            'pondok_arab' => $p->nama_arab ?: (string) pengaturan('pondok.nama_arab', ''),
            'lokasi_arab' => $p->lokasi_arab,
            'program_latin' => $p->nama_latin ?: RedaksiIjazah::PROGRAM_LATIN,
            'pondok_latin' => mb_strtoupper((string) pengaturan('pondok.nama', '')),
            'nspp' => $p->nspp,
            'lokasi_latin' => mb_strtoupper(implode(' - ', array_filter([$identitas['desa'] ?? null, $identitas['kabupaten'] ?? null, 'Indonesia']))),
            'redaksi' => RedaksiIjazah::untuk($s['jk'], $p->redaksi_mengajar),
            'nama' => $s['nama'],
            'nama_ayah' => $s['nama_ayah'],
            'qaid' => AngkaArab::dari($s['qaid']),
            'lahir' => $s['tempat_lahir'].($s['tanggal_lahir'] === null ? '' : '، '.self::tanggal($s['tanggal_lahir'])),
            'tahun_hijriah' => AngkaArab::dari(Hijriah::dari($lulus)['tahun']),
            'tahun_masehi' => AngkaArab::dari($lulus->year),
            'hasil' => $hasil === null ? '' : AngkaArab::dari(rtrim(rtrim(number_format($hasil, 1, '.', ''), '0'), '.')),
            'predikat' => $s['predikat'],
            'kota' => $p->kota_arab,
            'tanggal' => self::tanggal($terbit),
            'direktur' => $p->direktur_nama,
            'kepala' => $p->kepala_nama,
        ];
    }

    private static function tanggal(CarbonInterface $t): string
    {
        return AngkaArab::dari($t->day).' '.DataRaporPondok::BULAN_ARAB[(int) $t->month].' '.AngkaArab::dari($t->year);
    }
}
