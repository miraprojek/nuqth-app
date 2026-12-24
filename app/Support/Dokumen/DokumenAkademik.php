<?php

namespace App\Support\Dokumen;

use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Enums\TemplateRapor;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\RencanaAjar;
use App\Models\Skl;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianPeserta;
use App\Models\Yayasan;
use App\Queries\Akademik\DataRapor;
use App\Support\Surat\LogoSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Ujian\QrPeserta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * PDF & Excel dokumen akademik (SPEC §6.3): rapor (template nasional / diniyah Arab RTL), legger,
 * SKL ber-QR, dan kartu peserta CBT. Hanya membaca data; pencatatan lewat Action pemanggil.
 */
final class DokumenAkademik
{
    public function __construct(
        private readonly DataRapor $data,
        private readonly DokumenSantri $dokumen,
    ) {}

    /**
     * Rapor satu kelas dalam satu PDF (satu santri per halaman). Rapor final/terbit memakai snapshot;
     * draf dihitung langsung dan diberi tanda air "DRAF".
     *
     * @param  list<int>|null  $santriIds  null = semua anggota kelas
     */
    public function raporKelas(Kelas $kelas, Semester $semester, ?array $santriIds = null): string
    {
        $pengaturan = PengaturanRapor::untukUnit($kelas->unit_id);
        $rekap = $this->data->kelas($kelas, $semester);
        $tersimpan = Rapor::query()->withoutGlobalScopes()
            ->where('kelas_id', $kelas->id)
            ->where('semester', $semester->value)
            ->get()
            ->keyBy('santri_id');

        $halaman = [];

        foreach ($rekap['santri'] as $s) {
            if ($santriIds !== null && ! in_array($s['santri_id'], $santriIds, true)) {
                continue;
            }

            /** @var Rapor|null $r */
            $r = $tersimpan->get($s['santri_id']);
            $beku = $r !== null && $r->status !== StatusRapor::Draft && is_array($r->data) && $r->data !== [];

            $halaman[] = [
                'data' => $beku ? $r->data : $this->data->snapshot($rekap, $s['santri_id']),
                'draf' => ! $beku,
                'nomor' => $r?->nomor,
                'predikat_sikap' => $r?->predikat_sikap,
                'sikap' => $r?->sikap,
                'catatan' => $r?->catatan_wali_kelas,
            ];
        }

        $view = $pengaturan->template === TemplateRapor::Diniyah ? 'dokumen.rapor-diniyah' : 'dokumen.rapor-nasional';

        return $this->pdf($view, [
            'rapor' => $halaman,
            'kop' => self::kop($kelas->unit_id),
            'pengaturan' => $pengaturan,
            'tanggal' => ($pengaturan->tanggal_rapor ?? now())->translatedFormat('d F Y'),
        ]);
    }

    public function leggerPdf(Kelas $kelas, Semester $semester): string
    {
        $kelas->loadMissing('unit');

        return $this->pdf('dokumen.legger', ['kelas' => $kelas, 'rekap' => $this->data->kelas($kelas, $semester), 'kop' => self::kop($kelas->unit_id), 'lanskap' => true], 'landscape');
    }

    /** Legger sebagai berkas XLSX sementara; kembalikan path-nya. */
    public function leggerExcel(Kelas $kelas, Semester $semester): string
    {
        $rekap = $this->data->kelas($kelas, $semester);
        $path = storage_path('app/private/tmp/legger-'.$kelas->id.'-'.$semester->value.'-'.uniqid().'.xlsx');
        File::ensureDirectoryExists(dirname($path));

        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(["Legger {$kelas->nama} — {$rekap['tahun_ajaran']->nama} semester {$semester->getLabel()}"]));
        $writer->addRow(Row::fromValues([
            'No', 'NIS', 'Nama',
            ...array_map(fn (array $m): string => "{$m['nama']} (KKM {$m['kkm']})", $rekap['mapel']),
            'Jumlah', 'Rata-rata', 'Peringkat', 'Belum tuntas', 'Sakit', 'Izin', 'Alpa',
        ]));

        foreach ($rekap['santri'] as $i => $s) {
            $nilai = array_map(fn (array $m): ?float => $s['nilai'][$m['mapel_kelas_id']]['nilai'] ?? null, $rekap['mapel']);
            $writer->addRow(Row::fromValues([
                $i + 1, $s['nis'], $s['nama'], ...$nilai,
                $s['jumlah'], $s['rata'], $s['peringkat'],
                count(array_filter($s['nilai'], fn (array $n): bool => $n['tuntas'] === false)),
                $s['kehadiran']['sakit'], $s['kehadiran']['izin'], $s['kehadiran']['alpa'],
            ]));
        }

        $writer->close();

        return $path;
    }

    public function skl(Skl $skl): string
    {
        // Nama unit di kop mengikuti isi beku SKL, bukan nama unit sekarang.
        $kop = [...self::kop($skl->unit_id), ...array_filter(['lembaga' => $skl->data['unit']['nama'] ?? null])];

        return $this->pdf('dokumen.skl', ['skl' => $skl, 'd' => $skl->data ?? [], 'kop' => $kop, 'qr' => ['kode' => $skl->kode_verifikasi, 'url' => $skl->urlVerifikasi()]]);
    }

    /** @param Collection<int, UjianPeserta> $peserta */
    public function kartuUjian(Ujian $ujian, Collection $peserta): string
    {
        $peserta->loadMissing([
            'santri' => fn ($q) => $q->withoutGlobalScopes(),
            'kelas' => fn ($q) => $q->withoutGlobalScopes(),
        ]);

        return $this->pdf('dokumen.kartu-ujian', ['ujian' => $ujian, 'peserta' => $peserta, 'url' => route('cbt.masuk'), 'kop' => self::kop($ujian->unit_id)]);
    }

    /**
     * Kartu peserta event ber-QR (Tahap 12C-1): 8 kartu per A4, dipakai bersama CBT, Tulis, dan Lisan.
     *
     * @param  list<int>  $pesertaIds  urutan cetak
     */
    public function kartuEvent(UjianEvent $event, array $pesertaIds): string
    {
        $event->loadMissing('tahunAjaran');
        $urutan = array_flip($pesertaIds);
        $peserta = UjianEventPeserta::query()->with(['santri', 'kelas', 'ruang'])->whereIn('id', $pesertaIds)->get()->sortBy(fn (UjianEventPeserta $p): int => $urutan[$p->id]);

        return $this->pdf('dokumen.kartu-event', [
            'event' => $event,
            'kartu' => $peserta->map(fn (UjianEventPeserta $p): array => ['p' => $p, 'qr' => $this->dokumen->qr(QrPeserta::url($p))])->values(),
            'pakaiCbt' => $event->moda_utama->menerimaCbt(),
            'kop' => self::kop($event->unit_id),
        ]);
    }

    /**
     * Kop resmi unit (null = Pondok) dari ProfilSurat, logo sudah berupa data URI.
     *
     * @return array<string, string|null>
     */
    public static function kop(?int $unitId): array
    {
        $kop = ProfilSurat::kop(ProfilSurat::untuk($unitId));

        return [...$kop, 'logo' => LogoSurat::dataUri($kop['logo']), 'logo_yayasan' => LogoSurat::dataUri($kop['logo_yayasan'])];
    }

    /** RPP (umum/kejuruan) atau I'dad Tadris (kepesantrenan), sesuai jenisnya. */
    public function rencanaAjar(RencanaAjar $rencana): string
    {
        $rencana->loadMissing(['kelas.unit', 'penyusun.user', 'penyetuju', 'butir', 'mapelKelas.mapel' => fn ($q) => $q->withoutGlobalScopes()]);

        return $this->pdf('dokumen.'.$rencana->jenis->value, [
            'rencana' => $rencana,
            'mapel' => $rencana->mapelKelas->mapel,
            'tahunAjaran' => TahunAjaran::query()->withoutGlobalScopes()->whereKey($rencana->kelas->tahun_ajaran_id)->value('nama'),
            'kop' => self::kop($rencana->kelas->unit_id),
        ]);
    }

    /**
     * Satu-satunya pembuat PDF berkerangka resmi (docs/STANDAR-PDF.md).
     *
     * @param  array<string, mixed>  $data
     * @param  string|array<int, float|int>  $kertas
     */
    public function pdf(string $view, array $data, string $orientasi = 'portrait', string|array $kertas = 'a4'): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));

        $isi = Pdf::loadView($view, [
            ...$data,
            'pondok' => $this->pondok(),
            'fontArab' => FontArab::berkas(),
        ])->setPaper($kertas, $orientasi)->output();
        // DomPDF meninggalkan ±6 MB rujukan melingkar per PDF; tanpa ini cetak massal dan worker tes bisa melewati memory_limit.
        gc_collect_cycles();

        return $isi;
    }

    /** @return array{nama: string, alamat: string, telepon: string, email: string, kota: string, logo: string|null, yayasan: string|null} */
    private function pondok(): array
    {
        $logo = pengaturan('pondok.logo');

        return [
            'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
            'alamat' => (string) pengaturan('pondok.alamat', ''),
            'telepon' => (string) pengaturan('pondok.telepon', ''),
            'email' => (string) pengaturan('pondok.email', ''),
            'kota' => (string) pengaturan('pondok.kota_ttd', ''),
            'logo' => is_string($logo) && $logo !== '' ? $this->dokumen->gambarPublik($logo) : null,
            'yayasan' => Yayasan::query()->value('nama'),
        ];
    }
}
