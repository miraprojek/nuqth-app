<?php

namespace App\Support\Dokumen;

use App\Actions\Ujian\SimpanBeritaAcara;
use App\Enums\ModaUjian;
use App\Models\Kelas;
use App\Models\UjianAmplop;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianKepanitiaan;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Models\UjianRuangEvent;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugas;
use App\Models\UjianTulisJadwal;
use App\Queries\Ujian\EstimasiHonor;
use App\Queries\Ujian\LegerTulis;
use App\Queries\Ujian\RosterRuang;
use App\Support\Ekspor\SelAman;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pusat cetak ujian (Tahap 12C-2, D-162): satu katalog dokumen tulis/lisan/umum, dirender DomPDF memakai kerangka
 * resmi docs/STANDAR-PDF.md dan kop unit dari ProfilSurat (D-232; Arab lewat ArabPdf) atau XLSX lewat SelAman. Izin & audit tiap unduhan lewat CatatCetakUjian.
 * SK Panitia dan Surat Tugas selalu DRAF tanpa nomor (penomoran resmi menunggu modul persuratan 12G).
 */
final class DokumenUjian
{
    /** jenis → [judul, grup, moda (tulis|lisan|semua), format] */
    public const KATALOG = [
        'jadwal-tulis' => ['Jadwal ujian tulis', 'Tabel', 'tulis', ['pdf']],
        'penempatan' => ['Penempatan ruang & kursi', 'Tabel', 'tulis', ['pdf']],
        'pengawas' => ['Jadwal pengawas', 'Tabel', 'tulis', ['pdf']],
        'daftar-hadir' => ['Daftar hadir per ruang', 'Blangko', 'tulis', ['pdf']],
        'hadir-pengawas' => ['Daftar hadir pengawas', 'Blangko', 'tulis', ['pdf']],
        'denah-ruang' => ['Denah tempat duduk ruang', 'Tabel', 'tulis', ['pdf']],
        'nomor-meja' => ['Label nomor meja', 'Kartu & label', 'tulis', ['pdf']],
        'label-amplop' => ['Label amplop naskah', 'Kartu & label', 'tulis', ['pdf']],
        'berita-acara' => ['Berita acara pelaksanaan', 'Surat', 'tulis', ['pdf']],
        'leger' => ['Leger nilai tulis', 'Tabel', 'tulis', ['pdf', 'xlsx']],
        'kelompok-lisan' => ['Kelompok ujian lisan', 'Tabel', 'lisan', ['pdf']],
        'rotasi-lisan' => ['Rotasi pos ujian lisan', 'Tabel', 'lisan', ['pdf']],
        'giliran-lisan' => ['Urutan giliran per majelis', 'Tabel', 'lisan', ['pdf']],
        'papan-pintu' => ['Papan pintu pos lisan', 'Kartu & label', 'lisan', ['pdf']],
        'kartu-lisan' => ['Kartu giliran peserta lisan', 'Kartu & label', 'lisan', ['pdf']],
        'blangko-penilaian' => ['Blangko penilaian penguji', 'Blangko', 'lisan', ['pdf']],
        'rekap-lisan' => ['Rekap nilai majelis lisan', 'Blangko', 'lisan', ['pdf', 'xlsx']],
        'sk-panitia' => ['SK panitia (draf)', 'Surat', 'semua', ['pdf']],
        'surat-tugas' => ['Surat tugas (draf)', 'Surat', 'semua', ['pdf']],
        'tugas' => ['Pembagian tugas ujian', 'Tabel', 'semua', ['pdf']],
        'honor' => ['Estimasi honor per orang', 'Tabel', 'semua', ['pdf']],
        'nominatif' => ['Nominatif honor', 'Tabel', 'semua', ['xlsx']],
        'rab' => ['Draf RAB', 'Tabel', 'semua', ['pdf']],
    ];

    public function __construct(private readonly DokumenAkademik $dokumen, private readonly DokumenSantri $santri) {}

    /**
     * Jenis dokumen yang relevan untuk moda event.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: list<string>}>
     */
    public static function katalog(UjianEvent $event): array
    {
        $boleh = match ($event->moda_utama) {
            ModaUjian::Lisan => ['lisan', 'semua'],
            ModaUjian::Campuran => ['tulis', 'lisan', 'semua'],
            default => ['tulis', 'semua'],
        };

        return array_filter(self::KATALOG, fn (array $k): bool => in_array($k[2], $boleh, true));
    }

    /**
     * @param  array<string, scalar|null>  $rincian  kelas_id, tanggal, majelis_id, per_halaman
     * @return array{isi: string, nama: string, mime: string}
     */
    public function buat(UjianEvent $event, string $jenis, string $format, array $rincian = []): array
    {
        $k = self::katalog($event)[$jenis] ?? throw new NotFoundHttpException;
        abort_unless(in_array($format, $k[3], true), 404);
        $nama = str($k[0])->slug().'-'.str($event->nama)->slug().'.'.$format;

        if ($format === 'xlsx') {
            return ['isi' => self::xlsx($this->baris($event, $jenis, $rincian)), 'nama' => $nama, 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        }

        [$data, $orientasi] = $this->data($event, $jenis, $rincian);

        return ['isi' => $this->dokumen->pdf("dokumen.ujian.{$jenis}", ['event' => $event, 'judul' => $k[0], 'kop' => DokumenAkademik::kop($event->unit_id), 'lanskap' => $orientasi === 'landscape', ...$data], $orientasi), 'nama' => $nama, 'mime' => 'application/pdf'];
    }

    /**
     * @param  array<string, scalar|null>  $r
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function data(UjianEvent $e, string $jenis, array $r): array
    {
        return match ($jenis) {
            'jadwal-tulis' => [['jadwal' => UjianTulisJadwal::query()->where('ujian_event_id', $e->id)->with(['mapel:id,nama', 'kelas.kelasModel:id,nama'])->orderBy('mulai')->get()
                ->groupBy(fn (UjianTulisJadwal $j): string => $j->tanggal->toDateString())], 'portrait'],
            'penempatan' => [['ruang' => UjianEventPeserta::query()->where('ujian_event_id', $e->id)->whereNotNull('ruang_id')->with(['santri:id,nama', 'kelas:id,nama', 'ruang:id,nama'])
                ->orderBy('ruang_id')->orderBy('kursi')->get()->groupBy(fn (UjianEventPeserta $p): string => $p->ruang->nama)], 'portrait'],
            'pengawas' => [['tugas' => UjianSesiPengawas::query()->where('ujian_event_id', $e->id)->where('status', 'bertugas')->with(['pegawai.user:id,name', 'ruangSesi.ruang:id,nama'])
                ->orderBy('tanggal')->orderBy('sesi_ke')->get()->groupBy(fn (UjianSesiPengawas $p): string => $p->tanggal->toDateString().'|'.$p->sesi_ke)], 'portrait'],
            'daftar-hadir', 'berita-acara' => [['ruang' => $this->ruangSesi($e, $r, $jenis === 'berita-acara')], 'portrait'],
            'hadir-pengawas' => [['hari' => UjianSesiPengawas::query()->where('ujian_event_id', $e->id)->where('status', 'bertugas')
                ->when(! empty($r['tanggal']), fn ($q) => $q->whereDate('tanggal', (string) $r['tanggal']))->with(['pegawai.user:id,name', 'ruangSesi.ruang:id,nama'])
                ->orderBy('tanggal')->orderBy('sesi_ke')->orderByRaw('ujian_ruang_sesi_id is null')->orderBy('ujian_ruang_sesi_id')->get()->groupBy(fn (UjianSesiPengawas $p): string => $p->tanggal->toDateString()),
                'ketua' => UjianKepanitiaan::query()->where('ujian_event_id', $e->id)->where('jabatan', 'like', 'Ketua%')->with('pegawai.user:id,name')->orderBy('urutan')->first()?->pegawai->nama()], 'portrait'],
            'denah-ruang' => $this->denah($e),
            'nomor-meja' => [['peserta' => UjianEventPeserta::query()->where('ujian_event_id', $e->id)->whereNotNull('ruang_id')->whereNotNull('kursi')
                ->with(['santri:id,nama', 'kelas:id,nama', 'ruang:id,nama'])->orderBy('ruang_id')->orderBy('kursi')->get()], 'portrait'],
            'label-amplop' => [['amplop' => UjianAmplop::query()->whereIn('ujian_tulis_jadwal_id', UjianTulisJadwal::query()->where('ujian_event_id', $e->id)->select('id'))
                ->with(['jadwal.mapel:id,nama', 'ruangSesi.ruang:id,nama'])->orderBy('kode')->get(), 'qr' => fn (string $isi): string => $this->santri->qr($isi)], 'portrait'],
            'leger' => [['leger' => LegerTulis::untuk($e, (int) ($r['kelas_id'] ?? 0)), 'kelas' => Kelas::query()->withoutGlobalScopes()->find($r['kelas_id'] ?? 0)], 'landscape'],
            'kelompok-lisan' => [['kelompok' => UjianLisanKelompok::query()->where('ujian_event_id', $e->id)->orderBy('urutan')->with(['peserta.santri:id,nama', 'peserta.kelas:id,nama'])->get()], 'portrait'],
            'rotasi-lisan' => [['pos' => UjianLisanPos::query()->where('ujian_event_id', $e->id)->with('mapel:id,nama')->orderBy('kode')->get(),
                'slot' => $this->majelis($e)->groupBy(fn (UjianLisanMajelis $m): string => $m->tanggal->toDateString().'|'.$m->sesi_ke)], 'landscape'],
            'giliran-lisan', 'blangko-penilaian', 'rekap-lisan' => [['majelis' => $this->majelis($e, $r['majelis_id'] ?? null, true)], $jenis === 'blangko-penilaian' ? 'landscape' : 'portrait'],
            'papan-pintu' => [['pos' => UjianLisanPos::query()->where('ujian_event_id', $e->id)->with(['mapel:id,nama', 'ruang:id,nama'])->orderBy('kode')->get(),
                'majelis' => $this->majelis($e)->groupBy('ujian_lisan_pos_id')], 'landscape'],
            'kartu-lisan' => [['peserta' => UjianEventPeserta::query()->where('ujian_event_id', $e->id)->whereNotNull('lisan_kelompok_id')->with(['santri:id,nama', 'kelas:id,nama'])
                ->orderBy('lisan_kelompok_id')->orderBy('lisan_urutan')->get(),
                'giliran' => UjianLisanGiliran::query()->whereHas('majelis', fn ($q) => $q->where('ujian_event_id', $e->id))->with('majelis.pos:id,kode,mapel_id', 'majelis.pos.mapel:id,nama')
                    ->get()->sortBy(fn (UjianLisanGiliran $g): string => $g->majelis->mulai->format('YmdHi'))->groupBy('ujian_event_peserta_id'),
                'perHalaman' => in_array((int) ($r['per_halaman'] ?? 4), [2, 4, 8], true) ? (int) ($r['per_halaman'] ?? 4) : 4], 'portrait'],
            'sk-panitia' => [['panitia' => UjianKepanitiaan::query()->where('ujian_event_id', $e->id)->with('pegawai.user:id,name')->orderBy('urutan')->get()], 'portrait'],
            'surat-tugas' => [['orang' => $this->penugasan($e)], 'portrait'],
            'tugas' => [['tugas' => UjianTugas::query()->where('ujian_event_id', $e->id)->orderBy('urutan')->with(['petugas.pegawai.user:id,name', 'petugas.santri:id,nama'])->get()], 'portrait'],
            'honor', 'rab' => [['honor' => EstimasiHonor::untuk($e)], 'portrait'],
            default => throw new NotFoundHttpException,
        };
    }

    /**
     * @param  array<string, scalar|null>  $r
     * @return list<list<scalar|null>>
     */
    private function baris(UjianEvent $e, string $jenis, array $r): array
    {
        if ($jenis === 'nominatif') {
            $h = EstimasiHonor::untuk($e);
            $kat = array_keys(EstimasiHonor::TARIF);

            return [
                ["Nominatif estimasi honor (bruto, belum dipotong pajak): {$e->nama}"],
                ['No', 'Nama', ...array_map(fn (string $k): string => EstimasiHonor::TARIF[$k][0].' ('.EstimasiHonor::TARIF[$k][1].')', $kat), 'Jumlah (Rp)', 'Tanda tangan'],
                ...array_map(fn (array $b, int $i): array => [$i + 1, $b['nama'], ...array_map(fn (string $k): int => $b['rincian'][$k] ?? 0, $kat), $b['jumlah'], ''], $h['baris'], array_keys($h['baris'])),
                ['', 'Total', ...array_fill(0, count($kat), ''), $h['total_honor'], ''],
            ];
        }

        if ($jenis === 'leger') {
            $l = LegerTulis::untuk($e, (int) ($r['kelas_id'] ?? 0));

            return [
                ["Leger nilai tulis: {$e->nama}"],
                ['No', 'Nama', ...array_map(fn (array $m): string => $m['nama'], $l['mapel']), 'Rata-rata', 'Peringkat'],
                ...array_map(fn (array $b): array => [$b['no'], $b['nama'], ...array_map(fn (array $m): mixed => $b['nilai'][$m['id']] ?? null, $l['mapel']), $b['rata'], $b['peringkat']], $l['baris']),
            ];
        }

        $baris = [["Rekap nilai lisan: {$e->nama}"], ['Pos', 'Mata uji', 'Kelompok', 'Giliran', 'No peserta', 'Nama', 'Kehadiran', 'Nilai skala', 'Nilai']];

        foreach ($this->majelis($e, $r['majelis_id'] ?? null, true) as $m) {
            foreach ($m->giliran as $g) {
                $baris[] = [$m->pos->kode, $m->pos->mapel->nama, $m->kelompok->nama, $g->nomor, $g->peserta->no_peserta, $g->peserta->santri->nama,
                    $g->kehadiran?->getLabel(), $g->nilai_skala === null ? null : (float) $g->nilai_skala, $g->nilai === null ? null : (float) $g->nilai];
            }
        }

        return $baris;
    }

    /**
     * Denah semua ruang; lanskap bila ada ruang lebih dari lima kolom (DomPDF memakai satu orientasi per berkas).
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function denah(UjianEvent $e): array
    {
        $ruang = UjianRuangEvent::query()->where('ujian_event_id', $e->id)->with('ruang:id,nama')->orderBy('urutan')->orderBy('id')->get();

        return [['ruang' => $ruang, 'peserta' => UjianEventPeserta::query()->where('ujian_event_id', $e->id)->whereNotNull('ruang_id')->whereNotNull('kursi')
            ->with(['santri:id,nama', 'kelas:id,nama'])->get()->groupBy('ruang_id')->map(fn (Collection $p): Collection => $p->keyBy('kursi'))],
            (int) $ruang->max('kolom') > 5 ? 'landscape' : 'portrait'];
    }

    /** @return Collection<int, UjianLisanMajelis> */
    private function majelis(UjianEvent $e, mixed $id = null, bool $giliran = false): Collection
    {
        return UjianLisanMajelis::query()->where('ujian_event_id', $e->id)->when(is_numeric($id), fn ($q) => $q->whereKey((int) $id))
            ->with(['pos.mapel:id,nama', 'pos.ruang:id,nama', 'kelompok:id,nama'])
            ->when($giliran, fn ($q) => $q->with(['giliran' => fn ($g) => $g->orderBy('posisi'), 'giliran.peserta.santri:id,nama', 'giliran.peserta.kelas:id,nama']))
            ->orderBy('mulai')->orderBy('ujian_lisan_pos_id')->get();
    }

    /**
     * @param  array<string, scalar|null>  $r
     * @return list<array{rs: UjianRuangSesi, peserta: list<array<string, mixed>>, jadwal: string, pengawas: string, daftarPengawas: list<array{nama: string, nomor: string}>, ttd: string|null}>
     */
    private function ruangSesi(UjianEvent $e, array $r, bool $ba): array
    {
        $rs = UjianRuangSesi::query()->where('ujian_event_id', $e->id)->when(! empty($r['tanggal']), fn ($q) => $q->whereDate('tanggal', (string) $r['tanggal']))
            ->when($ba, fn ($q) => $q->whereNotNull('ba_final_pada'))->with('ruang:id,nama')->orderBy('tanggal')->orderBy('sesi_ke')->orderBy('ruang_id')->get();
        $pengawas = UjianSesiPengawas::query()->whereIn('ujian_ruang_sesi_id', $rs->modelKeys())->where('status', 'bertugas')->with('pegawai.user:id,name')->get()->groupBy('ujian_ruang_sesi_id');

        return $rs->map(fn (UjianRuangSesi $x): array => [
            'rs' => $x, 'peserta' => RosterRuang::peserta($x),
            'jadwal' => RosterRuang::jadwal($x)->map(fn (UjianTulisJadwal $j): string => $j->mapel->nama.' tk '.$j->tingkat)->implode(' · '),
            'pengawas' => ($pengawas[$x->id] ?? collect())->map(fn (UjianSesiPengawas $p): string => $p->pegawai->nama())->implode(', '),
            'daftarPengawas' => ($pengawas[$x->id] ?? collect())->map(fn (UjianSesiPengawas $p): array => ['nama' => $p->pegawai->nama(), 'nomor' => NomorPegawai::label($p->pegawai->niy)])->values()->all(),
            'ttd' => $ba && $x->ttd_path !== null && Storage::disk(SimpanBeritaAcara::DISK)->exists($x->ttd_path)
                ? 'data:image/png;base64,'.base64_encode((string) Storage::disk(SimpanBeritaAcara::DISK)->get($x->ttd_path)) : null,
        ])->all();
    }

    /**
     * Semua penugasan per orang (pegawai) untuk draf surat tugas.
     *
     * @return list<array{nama: string, tugas: list<string>}>
     */
    private function penugasan(UjianEvent $e): array
    {
        $orang = [];
        $tambah = function (string $nama, string $tugas) use (&$orang): void {
            $orang[$nama][] = $tugas;
        };

        foreach (UjianKepanitiaan::query()->where('ujian_event_id', $e->id)->with('pegawai.user:id,name')->get() as $p) {
            $tambah($p->pegawai->nama(), "Panitia — {$p->jabatan}".($p->seksi ? " ({$p->seksi})" : ''));
        }

        foreach (UjianSesiPengawas::query()->where('ujian_event_id', $e->id)->where('status', 'bertugas')->with(['pegawai.user:id,name', 'ruangSesi.ruang:id,nama'])->orderBy('tanggal')->get() as $p) {
            $tambah($p->pegawai->nama(), 'Pengawas '.($p->ruangSesi?->ruang->nama ?? 'cadangan').', '.$p->tanggal->translatedFormat('l, d F Y')." sesi {$p->sesi_ke}");
        }

        foreach (UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $e->id))->whereNotNull('pegawai_id')->with(['pegawai.user:id,name', 'pos.mapel:id,nama'])->orderBy('tanggal')->get() as $u) {
            $tambah($u->pegawai->nama(), "{$u->peran->getLabel()} penguji pos {$u->pos->kode} ({$u->pos->mapel->nama}), ".$u->tanggal->translatedFormat('l, d F Y'));
        }

        ksort($orang);

        return array_map(fn (string $n, array $t): array => ['nama' => $n, 'tugas' => $t], array_keys($orang), $orang);
    }

    /** @param  list<list<scalar|null>>  $baris */
    private static function xlsx(array $baris): string
    {
        $path = storage_path('app/private/tmp/ujian-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $w = new Writer;
        $w->openToFile($path);

        foreach ($baris as $b) {
            $w->addRow(Row::fromValues(SelAman::baris($b)));
        }

        $w->close();
        $isi = (string) file_get_contents($path);
        File::delete($path);

        return $isi;
    }
}
