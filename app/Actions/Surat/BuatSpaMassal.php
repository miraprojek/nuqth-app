<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Enums\StatusPenugasan;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\SuratKeluar;
use App\Queries\Surat\DataSurat;
use App\Support\Surat\AksesSurat;
use App\Support\Surat\ProfilSurat;
use App\Support\Surat\RedaksiSurat;
use Illuminate\Support\Collection;

/**
 * Buat draf SPA untuk semua pengurus di satu SK sah (D-228). R2. Satu surat per orang: rangkap jabatan digabung oleh `DataSurat`, penandatangan SK dilewati,
 * dan menjalankannya dua kali tidak membuat duplikat. SPA sah dari SK sebelumnya otomatis digantikan saat SPA barunya disahkan.
 *
 * Input: surat_keluar_id (SK), tanggal? (bawaan = tanggal SK), saksi?
 */
final class BuatSpaMassal extends Action
{
    use MengelolaSuratResmi;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Buat SPA massal dari SK';
    }

    public function permission(): string
    {
        return 'surat_resmi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return parent::authorize($actor, $input) && ($s === null || AksesSurat::kelola($actor, $s->unit_id));
    }

    public function rules(array $input): array
    {
        return [
            'surat_keluar_id' => self::aturanId(),
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'saksi' => ['nullable', 'array', 'max:2'],
            'saksi.*.nama' => ['nullable', 'string', 'max:150'],
            'saksi.*.jabatan' => ['required', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sk = self::kunci((int) $input['surat_keluar_id']);

        if ($sk->jenis_surat !== JenisSurat::SkPengurus || $sk->status !== StatusLayanan::Disahkan) {
            return ActionResult::rejected('SPA hanya bisa dibuat dari SK pengurus yang sudah sah.');
        }

        $lampiran = DataSurat::lampiranSah((int) $sk->masa_khidmat_id);
        $milikSk = array_column($sk->data['isi']['lampiran'] ?? [], 'pegawai_id');
        $aktif = PenugasanPengurus::query()->withoutGlobalScope('unit')->whereIn('id', $lampiran->pluck('penugasan_id'))->where('status', StatusPenugasan::Aktif->value)->pluck('id')->all();
        /** @var Collection<int, int> $penerima urut sesuai susunan pengurus */
        $penerima = $lampiran->filter(fn (array $b): bool => in_array($b['pegawai_id'], $milikSk, true) && in_array($b['penugasan_id'], $aktif, true))->pluck('pegawai_id')->unique()
            ->reject(fn (int $id): bool => $id === $sk->penandatangan_pegawai_id)->values();
        $ada = SuratKeluar::query()->withoutGlobalScope('unit')->where('jenis_surat', JenisSurat::Spa->value)->where('masa_khidmat_id', $sk->masa_khidmat_id)->whereIn('pegawai_id', $penerima)
            ->whereIn('status', [StatusLayanan::Draf->value, StatusLayanan::Diajukan->value, StatusLayanan::Disahkan->value])->lockForUpdate()->get()->groupBy('pegawai_id');
        $profil = ProfilSurat::untuk($sk->unit_id);
        $rincian = [...RedaksiSurat::rincian(JenisSurat::Spa), ...(isset($input['saksi']) ? ['saksi' => array_values($input['saksi'])] : [])];
        $ids = [];

        foreach ($penerima as $pegawaiId) {
            $milik = $ada->get($pegawaiId, collect());

            // Draf yang masih terbuka sudah memuat jabatan terbaru; SPA sah dari SK ini berarti duplikat.
            if ($milik->contains(fn (SuratKeluar $s): bool => $s->status !== StatusLayanan::Disahkan || $s->induk_id === $sk->id)) {
                continue;
            }

            $ids[] = SuratKeluar::query()->create([
                'jenis_surat' => JenisSurat::Spa, 'kunci_penerbit' => $sk->kunci_penerbit, 'unit_id' => $sk->unit_id, 'kode' => $profil['kode_jenis'][JenisSurat::Spa->value], 'masa_khidmat_id' => $sk->masa_khidmat_id,
                'induk_id' => $sk->id, 'menggantikan_id' => $milik->first()?->id, 'alasan_ganti' => $milik->isEmpty() ? null : "Mengikuti SK {$sk->nomor}", 'pegawai_id' => $pegawaiId, 'kunci_spa' => "{$sk->id}-{$pegawaiId}",
                'tanggal' => $input['tanggal'] ?? $sk->tanggal->toDateString(), 'koreksi_hijriah' => $sk->koreksi_hijriah, 'tujuan' => '', 'perihal' => 'Pengangkatan dan Pemberian Amanah', 'isi' => '', 'isi_json' => $rincian,
                'penandatangan_pegawai_id' => $sk->penandatangan_pegawai_id, 'penandatangan_nama' => $sk->penandatangan_nama, 'penandatangan_jabatan' => $sk->penandatangan_jabatan, 'penandatangan_nomor' => $sk->penandatangan_nomor,
                'status' => StatusLayanan::Draf,
            ])->id;
        }

        if ($ids === []) {
            return ActionResult::rejected('Semua pengurus di SK ini sudah punya SPA. Tidak ada yang dibuat.');
        }

        $dilewati = $penerima->count() - count($ids);
        $tanpaAsal = Pegawai::query()->withoutGlobalScope('unit')->whereIn('id', SuratKeluar::query()->withoutGlobalScope('unit')->whereKey($ids)->select('pegawai_id'))->whereNull('asal_daerah')->count();
        $pesan = count($ids).' draf SPA dibuat'.($dilewati > 0 ? ", {$dilewati} orang sudah punya SPA." : '.');

        return ActionResult::ok(data: ['ids' => $ids], subject: $sk, before: [], after: ['dibuat' => count($ids), 'dilewati' => $dilewati], message: $pesan,
            warnings: $tanpaAsal > 0 ? ["{$pesan} {$tanpaAsal} orang belum punya asal daerah; kolomnya dicetak kosong."] : []);
    }
}
