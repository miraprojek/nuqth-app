<?php

namespace App\Support\Koperasi;

use App\Enums\JenisDokumenVerifikasi;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusKoperasi;
use App\Models\DokumenVerifikasi;
use App\Models\KoperasiOpname;
use App\Models\KoperasiPo;
use App\Models\KoperasiShift;
use App\Models\KoperasiShu;
use App\Models\Unit;
use App\Models\Yayasan;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Dokumen\KopLembaga;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Dokumen resmi koperasi: Laporan Shift, Purchase Order, Berita Acara Stock Opname (D-211), dan SHU (D-213). Isinya selalu dari `data` beku.
 * Halaman verifikasi publik hanya menerima nama lembaga, outlet, dan nomor; tanpa nominal dan tanpa nama vendor.
 */
final class DokumenKoperasi
{
    /** @var array<string, array{model: class-string<KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu>, tabel: string, verifikasi: JenisDokumenVerifikasi, nama: string, izin: string}> */
    public const JENIS = [
        'shift' => ['model' => KoperasiShift::class, 'tabel' => 'koperasi_shift', 'verifikasi' => JenisDokumenVerifikasi::LaporanShift, 'nama' => 'laporan-shift', 'izin' => 'koperasi.view'],
        'po' => ['model' => KoperasiPo::class, 'tabel' => 'koperasi_po', 'verifikasi' => JenisDokumenVerifikasi::PoKoperasi, 'nama' => 'purchase-order', 'izin' => 'koperasi.view'],
        'opname' => ['model' => KoperasiOpname::class, 'tabel' => 'koperasi_opname', 'verifikasi' => JenisDokumenVerifikasi::BaOpname, 'nama' => 'ba-stock-opname', 'izin' => 'koperasi.view'],
        'shu' => ['model' => KoperasiShu::class, 'tabel' => 'koperasi_shu', 'verifikasi' => JenisDokumenVerifikasi::ShuKoperasi, 'nama' => 'shu-koperasi', 'izin' => 'keuangan.laporan'],
    ];

    private const FINAL = [StatusKoperasi::Diverifikasi, StatusKoperasi::Dipesan, StatusKoperasi::Sebagian, StatusKoperasi::Diterima, StatusKoperasi::Ditutup, StatusKoperasi::Disahkan];

    public function __construct(private readonly DokumenAkademik $pdf, private readonly VerifikasiDokumenService $verifikasi) {}

    /** Isi sudah dibekukan dan dokumennya boleh dicetak. */
    public static function siap(KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m): bool
    {
        return $m->data !== null && in_array($m->status, self::FINAL, true);
    }

    public static function cari(string $jenis, int $id): KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu
    {
        return self::JENIS[$jenis]['model']::query()->withoutGlobalScopes(['unit'])->findOrFail($id);
    }

    /** Idempoten: isi beku yang sama memakai kode yang sama. */
    public function terbitkan(string $jenis, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m, ?int $userId): DokumenVerifikasi
    {
        $unit = Unit::query()->findOrFail($m->unit_id);
        $t = Carbon::parse($m->data['tanggal'] ?? $m->data['dibuka_at'] ?? null);

        return $this->verifikasi->terbitkan([
            'jenis' => self::JENIS[$jenis]['verifikasi'], 'unit_id' => $unit->id, 'subjek_type' => 'unit', 'subjek_id' => $unit->id,
            'periode_label' => self::periode($unit, $m), 'tahun_semester' => $t->month >= 7 ? $t->year.'-1' : ($t->year - 1).'-2', 'nomor_dokumen' => $m->nomor, 'final' => true,
            'payload' => ['jenis' => $jenis, 'id' => $m->id, 'isi' => $m->data],
            'metadata' => ['lembaga' => $unit->nama, 'cakupan' => $m instanceof KoperasiShu ? 'SHU Koperasi Tahun '.$m->tahun : 'Outlet '.$m->outlet->nama],
        ], $userId);
    }

    /** PO yang dibatalkan setelah dicetak tidak boleh lagi terbaca sah. */
    public static function cabut(string $jenis, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m, string $alasan, ?int $userId): void
    {
        self::kueri($jenis, $m)->where('status', StatusDokumenVerifikasi::Sah->value)
            ->update(['status' => StatusDokumenVerifikasi::Dicabut->value, 'dicabut_at' => now(), 'dicabut_oleh' => $userId, 'alasan_cabut' => mb_substr($alasan, 0, 255)]);
    }

    public static function dicabut(string $jenis, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m): bool
    {
        return self::kueri($jenis, $m)->where('status', StatusDokumenVerifikasi::Dicabut->value)->exists();
    }

    public function pdf(string $jenis, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m, DokumenVerifikasi $dok): string
    {
        return $this->pdf->pdf('dokumen.koperasi.'.$jenis, ['d' => $m->data, 'kop' => KopLembaga::untuk(Unit::query()->findOrFail($m->unit_id)), 'qr' => ['kode' => $dok->kode, 'url' => $dok->url()]]);
    }

    /**
     * Laporan berjalan tanpa QR (D-215). Tanpa unit, kopnya memakai nama yayasan.
     *
     * @param  array<string, mixed>  $l
     */
    public function laporan(array $l, ?int $unitId): string
    {
        $kop = $unitId === null
            ? ['unit' => (string) (Yayasan::query()->value('nama') ?: pengaturan('pondok.nama', 'Pondok Pesantren')), 'yayasan' => null, 'npsn' => null,
                'alamat' => (string) pengaturan('pondok.alamat', ''), 'kontak' => KopLembaga::kontak(pengaturan('pondok.telepon'), pengaturan('pondok.email'))]
            : KopLembaga::untuk(Unit::query()->withoutGlobalScopes()->findOrFail($unitId));

        return $this->pdf->pdf('dokumen.koperasi.laporan', ['l' => $l, 'kop' => $kop]);
    }

    /** @return Builder<DokumenVerifikasi> */
    private static function kueri(string $jenis, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m): Builder
    {
        return DokumenVerifikasi::query()->withoutGlobalScopes()->where('jenis_dokumen', self::JENIS[$jenis]['verifikasi']->value)
            ->where('subjek_type', 'unit')->where('subjek_id', $m->unit_id)->where('nomor_dokumen', $m->nomor);
    }

    /** Memuat unit dan nomor, supaya dokumen berbeda tidak saling menandai DIGANTI (D-180). */
    private static function periode(Unit $unit, KoperasiShift|KoperasiPo|KoperasiOpname|KoperasiShu $m): string
    {
        return "{$unit->kode} · {$m->nomor}";
    }
}
