<?php

namespace App\Actions\Potensi\Data;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\RespondenPotensi;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusProfilPotensi;
use App\Models\PotensiButir;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiIqEksternal;
use App\Models\PotensiPersetujuan;
use App\Models\PotensiProfil;
use App\Models\Santri;
use App\Support\Dokumen\DokumenPotensi;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PenyusunProfil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use ZipArchive;

/**
 * Salinan data potensi satu santri (hak akses UU PDP): ZIP berisi JSON dan PDF laporan. Dimensi per butir dan kunci jawaban tidak ikut.
 * Data IQ hanya disertakan bila pemohon lolos `AksesPotensi::bolehIq()`, dan pembacaannya tercatat sebagai `potensi.iq.view`.
 */
final class EksporDataPotensiSantri extends Action
{
    use CakupanUnit;

    public function __construct(private readonly DokumenPotensi $dokumen, private readonly ActionRunner $runner) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ekspor data potensi santri';
    }

    public function permission(): string
    {
        return 'potensi_bk.data_ekspor';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return ! $actor->isAgent() && parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return ['santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
        $hasil = PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->with(['instrumen', 'lembar', 'sesi.unit', 'sesi.tahunAjaran', 'kelas.waliKelas', 'santri', 'verifikasi'])
            ->where('santri_id', $santri->id)->when(! AksesPotensi::bolehPenalaran($actor), fn ($q) => $q->where('jenis_analisis', '!=', 'PENALARAN'))->orderBy('dihitung_at')->get();
        $profil = PotensiProfil::query()->withoutGlobalScope('unit')->with(['santri', 'unit', 'tahunAjaran', 'penyetuju', 'verifikasi'])->where('santri_id', $santri->id)->where('status', StatusProfilPotensi::DisetujuiBk->value)->get();
        $iq = PersetujuanPotensi::saring(PotensiIqEksternal::query()->withoutGlobalScope('unit'), 'IQ')->where('santri_id', $santri->id)->get()->filter(fn (PotensiIqEksternal $i): bool => AksesPotensi::bolehIq($actor, $i->unit_id));

        $path = (string) tempnam(sys_get_temp_dir(), 'nq-potensi');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Berkas ZIP tidak bisa dibuat.');
        }

        $dataIq = $angka = [];

        foreach ($iq as $i) {
            $buka = $this->runner->run(app(BukaIqEksternal::class), $actor, ['iq_id' => $i->id, 'berkas' => true, 'keperluan' => 'ekspor data santri'])->data;
            $angka[$i->id] = $buka;
            $zip->addFromString("pdf/laporan-psikolog-{$i->id}.pdf", $buka['berkas']);
            $dataIq[] = ['tanggal_tes' => $i->tanggal_tes->toDateString(), 'alat_tes' => $i->alat_tes, 'skala' => $i->skala_skor, 'skor' => $buka['skor'], 'klasifikasi' => $buka['klasifikasi'], 'aspek' => $buka['aspek'],
                'rekomendasi_psikolog' => $buka['rekomendasi'], 'psikolog' => $i->psikolog_nama, 'lembaga' => $i->lembaga, 'terverifikasi' => $i->diverifikasi_at !== null];
        }

        foreach ($hasil as $h) {
            if ($h->verifikasi?->status === StatusDokumenVerifikasi::Sah) {
                $zip->addFromString('pdf/laporan-'.Str::lower($h->jenis_analisis)."-{$h->id}.pdf", $this->dokumen->laporan($h));
            }
        }

        foreach ($profil as $p) {
            $zip->addFromString("pdf/profil-potensi-{$p->id}.pdf", $this->dokumen->profil($p, PenyusunProfil::untukPembaca($p, $actor), $angka[$p->iq_eksternal_id] ?? null));
        }

        $zip->addFromString('data-potensi.json', (string) json_encode([
            'santri' => ['nama' => $santri->nama, 'nis' => $santri->nis], 'dibuat' => now()->toIso8601String(),
            'catatan' => 'Hasil yang persetujuannya dicabut dan profil yang belum disetujui BK tidak disertakan.',
            'persetujuan' => PotensiPersetujuan::query()->withoutGlobalScope('unit')->where('santri_id', $santri->id)->orderBy('id')->get()->map(fn (PotensiPersetujuan $x): array => [
                'cakupan' => $x->cakupan, 'cara' => $x->cara->value, 'disetujui' => $x->disetujui_at?->toDateTimeString(), 'dicabut' => $x->dicabut_at?->toDateTimeString()])->all(),
            'hasil' => $hasil->map(self::baris(...))->values()->all(), 'iq_psikolog' => $dataIq,
            'profil' => $profil->map(fn (PotensiProfil $p): array => ['tahun_ajaran' => $p->tahunAjaran->nama, 'semester' => $p->semester->value, 'disetujui' => $p->disetujui_at?->toDateTimeString(),
                'narasi' => collect(PenyusunProfil::untukPembaca($p, $actor)['narasi'])->except(['silang'])->all(), 'rekomendasi' => $p->ringkasan['rekomendasi'] ?? []])->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $zip->close();
        $ringkas = ['hasil' => $hasil->count(), 'profil' => $profil->count(), 'iq' => count($dataIq)];

        return ActionResult::ok(data: ['path' => $path, 'nama' => 'data-potensi-'.Str::slug($santri->nama).'.zip', ...$ringkas], subject: $santri, before: [], after: $ringkas, message: 'Salinan data potensi siap diunduh.');
    }

    /** @return array<string, mixed> */
    private static function baris(PotensiHasil $h): array
    {
        $nama = $h->instrumen->dimensiPakai()->mapWithKeys(fn (PotensiDimensi $d): array => [$d->kode => $d->nama])->all();
        $diri = $h->responden === RespondenPotensi::Santri && $h->jenis_analisis !== 'PENALARAN'; // soal penalaran tidak ikut agar bank soal tidak tersebar
        $teks = $diri ? $h->instrumen->butirPakai()->mapWithKeys(fn (PotensiButir $b): array => [$b->kode_butir => $b->teks])->all() : [];

        return [
            'asesmen' => $h->jenis_analisis === 'PENALARAN' ? 'Skor Penalaran (bukan IQ)' : $h->instrumen->nama, 'sesi' => $h->sesi->nama, 'tanggal' => $h->dihitung_at->toDateString(), 'pengisi' => $h->responden->getLabel(),
            'dimensi' => array_map(fn (string $k): array => ['nama' => $nama[$k] ?? '-', 'persen' => $h->persen[$k], 'kategori' => $h->kategori[$k] ?? null], array_keys($h->persen)),
            'narasi' => $h->narasi['paragraf'] ?? [],
            'jawaban' => array_values(array_filter(array_map(fn (string $k, mixed $v): ?array => isset($teks[$k]) ? ['pernyataan' => $teks[$k], 'jawaban' => $v] : null, array_keys($h->lembar->jawaban), $h->lembar->jawaban))),
        ];
    }
}
