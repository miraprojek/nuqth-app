<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLayanan;
use App\Models\PenugasanPengurus;
use App\Models\SuratKeluar;
use App\Queries\Surat\DataSurat;
use App\Support\Surat\AksesSurat;
use App\Support\Surat\PenomoranSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\ValidationException;

/**
 * Sahkan surat resmi: beri nomor, bekukan isi beserta kop dan logonya, lalu terbitkan QR (D-225, D-226). R2.
 * Pembuat dan pengaju tidak boleh mengesahkan, dan isi yang berubah sejak diajukan ditolak. Input: surat_keluar_id
 */
final class SahkanSurat extends Action
{
    use MengelolaSuratResmi;

    public function __construct(private readonly DataSurat $data, private readonly VerifikasiDokumenService $verifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Sahkan surat resmi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return $actor->userId !== null && ($s === null || AksesSurat::putuskan($actor, $s->unit_id));
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Diajukan) {
            return ActionResult::rejected('Surat ini tidak sedang diajukan.');
        }

        if (in_array($actor->userId, [$s->created_by, $s->diajukan_oleh], true)) {
            return ActionResult::rejected('Pembuat atau pengaju surat tidak boleh mengesahkannya sendiri.');
        }

        // Penghitung dikunci lebih dulu, jadi dua SK di masa yang sama tidak bisa sah bersamaan.
        $profil = ProfilSurat::untuk($s->unit_id);
        $nomor = PenomoranSurat::berikut($profil, $s->jenis_surat, $s->tanggal);
        self::pastikanBisaDisahkan($s);

        if (! hash_equals((string) $s->sidik_ajuan, self::sidik($s))) {
            throw ValidationException::withMessages(['surat_keluar_id' => 'Isi, kop, atau data pengurus berubah sejak surat diajukan. Kembalikan ke draf lalu ajukan ulang.']);
        }

        $data = [...$this->data->susun($s), 'nomor' => $nomor['nomor']];
        $dok = $this->verifikasi->terbitkan([
            'jenis' => $s->jenis_surat->verifikasi(), 'unit_id' => $s->unit_id, 'subjek_type' => 'surat', 'subjek_id' => $s->id, 'periode_label' => $nomor['nomor'], 'nomor_dokumen' => $nomor['nomor'],
            'tahun_semester' => $s->tanggal->month >= 7 ? $s->tanggal->year.'-1' : ($s->tanggal->year - 1).'-2', 'final' => true, 'payload' => ['id' => $s->id, 'isi' => $data],
            'metadata' => ['lembaga' => $data['kop']['lembaga'], 'cakupan' => $s->jenis_surat->cakupanPublik()],
        ], $actor->userId);
        $lama = $s->menggantikan_id === null ? null : self::kunci($s->menggantikan_id);

        if ($lama !== null) {
            $lama->forceFill(['status' => StatusLayanan::Diganti, 'kunci_spa' => null])->save();
            self::ubahVerifikasi($lama, StatusDokumenVerifikasi::Diganti, ['diganti_oleh_id' => $dok->id]);
        }

        $s->forceFill([...$nomor, 'data' => $data, 'dokumen_verifikasi_id' => $dok->id, 'status' => StatusLayanan::Disahkan, 'terbit_pada' => now(), 'diterbitkan_oleh' => $actor->userId,
            ...($s->jenis_surat === JenisSurat::Spa ? ['kunci_spa' => "{$s->induk_id}-{$s->pegawai_id}"] : [])])->save();
        $peringatan = $s->jenis_surat === JenisSurat::SkPengurus ? $this->terapkanSk($s, $lama) : [];

        return ActionResult::ok(data: ['id' => $s->id, 'nomor' => $s->nomor], subject: $s, before: ['status' => 'diajukan'],
            after: ['status' => 'disahkan', 'nomor' => $s->nomor, 'menggantikan_id' => $s->menggantikan_id], message: "Surat {$s->nomor} sah.", warnings: $peringatan);
    }

    /**
     * Catat nomor SK di penugasannya, dan ingatkan SPA dari SK lama yang pemegangnya tidak lagi tercantum.
     *
     * @return list<string>
     */
    private function terapkanSk(SuratKeluar $s, ?SuratKeluar $lama): array
    {
        /** @var list<array<string, mixed>> $baris */
        $baris = $s->data['isi']['lampiran'] ?? [];
        $lampiran = collect($baris);
        PenugasanPengurus::query()->withoutGlobalScope('unit')->whereIn('id', $lampiran->pluck('penugasan_id')->filter())->update(['nomor_sk' => $s->nomor]);
        $lepas = $lama === null ? 0 : SuratKeluar::query()->withoutGlobalScope('unit')->where('induk_id', $lama->id)->where('jenis_surat', JenisSurat::Spa->value)
            ->where('status', StatusLayanan::Disahkan->value)->whereNotIn('pegawai_id', $lampiran->pluck('pegawai_id')->filter())->count();

        return $lepas === 0 ? [] : ["Surat {$s->nomor} sah. {$lepas} SPA lama pemegangnya tidak ada di SK ini; cabut bila amanahnya berakhir."];
    }
}
