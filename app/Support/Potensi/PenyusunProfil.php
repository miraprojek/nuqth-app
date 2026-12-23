<?php

namespace App\Support\Potensi;

use App\Agent\Actor;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiIqEksternal;
use App\Models\PotensiProfil;
use App\Models\PotensiTeks;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Support\Akademik\Periode;
use App\Support\Format\AngkaId;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Menyusun isi Profil Potensi Terpadu dari hasil terbaru yang persetujuannya berlaku (§B7), dan membuang bagian yang tidak boleh dibaca (§B8). */
final class PenyusunProfil
{
    /** Profil tidak pernah memuat angka IQ; yang disimpan hanya ringkasan BK. */
    private const NAMA = ['KM' => 'km', 'EQ' => 'eq', 'SQ' => 'sq', 'PENALARAN' => 'penalaran'];

    /**
     * Hasil terbaru per jenis pada tahun ajaran bernama sama (lintas unit), dan hasil IQ terbaru yang sudah diverifikasi.
     *
     * @return array{hasil: array<string, PotensiHasil>, iq: PotensiIqEksternal|null}
     */
    public static function sumber(int $santriId, TahunAjaran $ta): array
    {
        $hasil = PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->with('instrumen')->where('santri_id', $santriId)->where('responden', 'SANTRI')
            ->whereIn('jenis_analisis', array_keys(self::NAMA))->whereHas('sesi', fn (Builder $q) => $q->withoutGlobalScope('unit')->whereIn('tahun_ajaran_id', Periode::setara($ta->id)))
            ->orderBy('dihitung_at')->orderBy('id')->get()->keyBy('jenis_analisis')->all();

        return ['hasil' => $hasil, 'iq' => PersetujuanPotensi::saring(PotensiIqEksternal::query()->withoutGlobalScope('unit'), 'IQ')->where('santri_id', $santriId)->whereNotNull('diverifikasi_at')
            ->orderByDesc('tanggal_tes')->orderByDesc('id')->first()];
    }

    /**
     * @param  array<string, PotensiHasil>  $hasil
     * @return array{ringkasan: array<string, mixed>, narasi_terpadu: array<string, mixed>}
     */
    public static function isi(Santri $santri, int $unitId, array $hasil, ?PotensiIqEksternal $iq): array
    {
        $teks = fn (string $kategori) => PotensiTeks::untuk($unitId, $kategori, 'PROFIL');
        $dimensi = array_map(fn (PotensiHasil $h): array => $h->instrumen->dimensiPakai()->mapWithKeys(fn (PotensiDimensi $d): array => [$d->kode => ['nama' => $d->nama, 'deskripsi' => array_map(strval(...), $d->deskripsi)]])->all(), $hasil);
        $nama = fn (string $j, array $kode): string => SusunNarasiKm::gabung(array_map(fn (string $k): string => $dimensi[$j][$k]['nama'], $kode));
        $ringkasan = $isian = [];
        $rekomendasi = array_fill_keys(array_keys(SusunNarasiTerpadu::BIDANG), []);

        if (($km = $hasil['KM'] ?? null) !== null) {
            $ringkasan['km'] = ['dominan' => $km->dominan, 'label_profil' => $km->label_profil, 'gaya_belajar' => $km->gaya_belajar, 'persen' => $km->persen, 'flag' => $km->flag_kualitas];

            if ($km->dominan !== []) {
                $isian['km'] = ['dominan' => $nama('KM', $km->dominan), 'label' => $km->label_profil === null ? '' : ", dengan profil {$km->label_profil}"];
            }

            foreach (array_slice($km->narasi['rekomendasi'] ?? [], 0, 2) as $r) {
                foreach (['belajar' => 'belajar', 'ekskul' => 'kegiatan', 'jurusan' => 'penjurusan'] as $dari => $ke) {
                    $rekomendasi[$ke][] = "{$r['nama']}: {$r[$dari]}";
                }
            }
        }

        foreach (['EQ', 'SQ'] as $j) {
            if (($h = $hasil[$j] ?? null) === null || $h->urutan === []) {
                continue;
            }

            ['kekuatan' => $kuat, 'area' => $area] = SusunNarasiEqSq::sorot($h->persen, $h->urutan);
            $kolom = fn (string $f): string => $dimensi[$j][$area ?? $kuat[0]]['deskripsi'][$f] ?? '';
            $label = LabelPotensi::peta($h->instrumen);
            $ringkasan[self::NAMA[$j]] = [
                'skor_total' => $h->skor_total, 'kategori_total' => $label(LabelPotensi::total($h->instrumen, $h->skor_total)), 'kekuatan' => $kuat, 'area_kembang' => $area === null ? [] : [$area],
                'persen' => $h->persen, 'kategori' => array_map($label, $h->kategori), 'flag' => $h->flag_kualitas,
            ];
            $isian[self::NAMA[$j]] = ['kekuatan' => $nama($j, $kuat), 'area' => $area === null ? 'semua bidang secara seimbang' : $dimensi[$j][$area]['nama'],
                'saran_santri' => $kolom('saran_santri'), 'saran_wali' => $kolom('saran_wali'), 'strategi' => $kolom('strategi_ustadz')];
        }

        if (($p = $hasil['PENALARAN'] ?? null) !== null) {
            $kelompok = PengolahHasil::kelompokNorma($p->unit_id, $p->kelas_id);
            $ringkasan['penalaran'] = ['benar' => (int) $p->skor_total, 'jumlah' => array_sum($p->maks), 'persentil' => $p->persentil, 'kelompok' => $kelompok, 'label' => 'Skor Penalaran (bukan IQ)'];

            if ($p->persentil !== null) {
                $isian['penalaran'] = ['persentil' => AngkaId::nilai($p->persentil, 0), 'kelompok' => $kelompok];
            }
        }

        if ($iq !== null) {
            $ringkasan['iq'] = ['tersedia' => true, 'tampil' => 'RINGKASAN', 'ringkasan' => $iq->ringkasan_untuk_wali_kelas];
            $isian['iq'] = ['ringkasan' => rtrim((string) $iq->ringkasan_untuk_wali_kelas, '.').'.'];
        }

        $silang = SusunNarasiTerpadu::silang(
            $teks('aturan_silang')->map(fn (PotensiTeks $t): array => ['judul' => (string) $t->judul, 'isi' => $t->isi, 'data' => $t->data ?? []])->all(),
            array_map(fn (PotensiHasil $h): array => ['persen' => $h->persen, 'dominan' => $h->dominan], array_intersect_key($hasil, array_flip(['KM', 'EQ', 'SQ']))),
        );

        foreach ($silang as $s) {
            array_unshift($rekomendasi[$s['bidang']], "{$s['judul']}: {$s['isi']}");
        }

        $ringkasan['rekomendasi'] = $rekomendasi;
        $ringkasan['sumber'] = [...array_combine(array_map(fn (string $j): string => self::NAMA[$j], array_keys($hasil)), array_map(fn (PotensiHasil $h): int => $h->id, array_values($hasil))), ...($iq === null ? [] : ['iq' => $iq->id])];

        return ['ringkasan' => $ringkasan, 'narasi_terpadu' => [
            ...SusunNarasiTerpadu::susun($isian, $teks('template_narasi')->map(fn (PotensiTeks $t): string => $t->isi)->all(), $santri->nama),
            'silang' => $silang, 'disclaimer' => (string) $teks('disclaimer')->first()?->isi,
        ]];
    }

    /**
     * Isi profil untuk satu pembaca: penalaran hanya BK, pimpinan, dan psikolog; ringkasan IQ untuk staf, dan untuk wali bila pondok mengizinkan.
     *
     * @return array{ringkasan: array<string, mixed>, narasi: array<string, mixed>, iq_angka: bool}
     */
    public static function untukPembaca(PotensiProfil $p, Actor $actor): array
    {
        $wali = AksesPotensi::waliDari($actor, $p->santri_id) && ! $actor->can('potensi.view');
        $izinWali = (bool) app(Settings::class)->get('potensi.iq_tampil_wali');
        $buang = [...(AksesPotensi::bolehPenalaran($actor) ? [] : ['penalaran']), ...($wali && ! $izinWali ? ['iq'] : [])];

        return [
            'ringkasan' => array_diff_key($p->ringkasan, array_flip([...$buang, 'sumber'])), 'narasi' => array_diff_key($p->narasi_terpadu, array_flip($buang)),
            'iq_angka' => $p->iq_eksternal_id !== null && ($wali ? $izinWali : AksesPotensi::bolehIq($actor, $p->unit_id)),
        ];
    }

    /** @return array<string, array<string, string>> km|eq|sq → kode dimensi → nama, dari instrumen yang dipakai saat profil disusun */
    public static function namaDimensi(PotensiProfil $p): array
    {
        $nama = [];

        foreach (PotensiHasil::query()->withoutGlobalScope('unit')->with('instrumen')->whereKey(array_filter([$p->hasil_km_id, $p->hasil_eq_id, $p->hasil_sq_id]))->get() as $h) {
            $nama[self::NAMA[$h->jenis_analisis]] = $h->instrumen->dimensiPakai()->mapWithKeys(fn (PotensiDimensi $d): array => [$d->kode => $d->nama])->all();
        }

        return $nama;
    }

    /** Unit profil = unit tahun ajaran; santri harus punya hubungan dengan unit itu lewat unit utama atau rombelnya. */
    public static function santriUnit(int $santriId, int $unitId): bool
    {
        return DB::table('santri')->where('id', $santriId)->where('unit_id', $unitId)->exists()
            || DB::table('kelas_santri as ks')->join('kelas as k', 'k.id', '=', 'ks.kelas_id')->where('ks.santri_id', $santriId)->where('k.unit_id', $unitId)->exists();
    }
}
