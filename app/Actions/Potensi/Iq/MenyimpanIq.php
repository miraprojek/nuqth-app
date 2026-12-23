<?php

namespace App\Actions\Potensi\Iq;

use App\Agent\Actor;
use App\Models\PotensiIqEksternal;
use App\Models\Santri;
use App\Support\AksesUnit;
use App\Support\Dokumen\BerkasPrivat;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Aturan dan penyimpanan hasil IQ psikolog yang dipakai input tunggal dan impor. Nilai disalin apa adanya, tidak pernah dihitung ulang (§B2). */
trait MenyimpanIq
{
    /** Unggahan sementara (belum terenkripsi) dan arsip terenkripsi, keduanya di disk `local`. */
    public const UNGGAHAN = 'potensi/iq-unggahan';

    public const ARSIP = 'potensi/iq';

    /** @return array<string, list<mixed>> */
    private static function aturan(string $awalan = ''): array
    {
        $a = [
            'tanggal_tes' => ['required', 'date', 'before_or_equal:today'],
            'alat_tes' => ['required', 'string', 'max:120'],
            'skala_skor' => ['nullable', 'string', 'max:60'],
            'skor_iq' => ['required', 'integer', 'between:40,160'],
            'klasifikasi_iq' => ['required', 'string', 'max:100'],
            'psikolog_nama' => ['required', 'string', 'max:150'],
            'psikolog_sipp' => ['nullable', 'string', 'max:60'],
            'lembaga' => ['nullable', 'string', 'max:150'],
            'rekomendasi_psikolog' => ['nullable', 'string', 'max:3000'],
        ];

        return array_combine(array_map(fn (string $k): string => $awalan.$k, array_keys($a)), array_values($a));
    }

    private function bolehInput(Actor $actor, ?int $unitId): bool
    {
        return $actor->isSystem() || ($actor->can('potensi_bk.iq_input') && AksesPotensi::bolehIq($actor) && ($unitId === null || AksesUnit::boleh($actor, $unitId)));
    }

    /**
     * @param  array<string, mixed>  $d
     *
     * @throws ValidationException
     */
    private function simpanIq(Actor $actor, Santri $santri, array $d, string $path, string $kunci = 'lampiran_path'): PotensiIqEksternal
    {
        PersetujuanPotensi::pastikan($santri->id, 'IQ');
        BerkasPrivat::periksa($path, self::UNGGAHAN, ['application/pdf'], kunci: $kunci);

        if (PotensiIqEksternal::query()->withoutGlobalScope('unit')->where('santri_id', $santri->id)->whereDate('tanggal_tes', $d['tanggal_tes'])->where('alat_tes', $d['alat_tes'])->exists()) {
            throw ValidationException::withMessages(['tanggal_tes' => 'Hasil dengan alat dan tanggal tes ini sudah tersimpan.']);
        }

        $disk = Storage::disk('local');
        $arsip = self::ARSIP.'/'.Str::uuid().'.enc';

        if (! $disk->put($arsip, Crypt::encryptString((string) $disk->get($path)))) {
            throw ValidationException::withMessages([$kunci => 'Berkas gagal disimpan. Coba lagi.']);
        }

        // Batal (dry_run atau galat): buang arsip. Berhasil: buang unggahan yang belum terenkripsi.
        DB::afterRollBack(fn () => $disk->delete($arsip));
        DB::afterCommit(fn () => $disk->delete($path));

        return PotensiIqEksternal::query()->create([
            'unit_id' => $santri->unit_id, 'santri_id' => $santri->id, 'tanggal_tes' => $d['tanggal_tes'], 'alat_tes' => $d['alat_tes'], 'skala_skor' => $d['skala_skor'] ?? null,
            'skor_iq_enc' => (string) $d['skor_iq'], 'klasifikasi' => $d['klasifikasi_iq'], 'aspek' => $d['aspek_iq'] ?? null, 'rekomendasi_psikolog' => $d['rekomendasi_psikolog'] ?? null,
            'psikolog_nama' => $d['psikolog_nama'], 'psikolog_sipp' => $d['psikolog_sipp'] ?? null, 'lembaga' => $d['lembaga'] ?? null, 'lampiran_path' => $arsip, 'diinput_oleh' => $actor->userId,
        ]);
    }
}
