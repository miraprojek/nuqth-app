<?php

namespace App\Actions\Cbt;

use App\Agent\Actor;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\UjianPeserta;
use App\Support\Cbt\SkorCbt;
use App\Support\Cbt\UrutanBeku;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan & penyimpanan bersama Action yang dijalankan peserta CBT mesin baru (D-146). */
trait SesiPeserta
{
    /** Masa tenggang jaringan setelah deadline (detik). */
    public const TENGGANG = 120;

    /** @param  array<string, mixed>  $input */
    protected function bolehPeserta(Actor $actor, array $input): bool
    {
        return $actor->isSystem() || ($actor->isPesertaUjian() && self::id($input, 'peserta_id') === $actor->pesertaUjianId);
    }

    /** @return array<string, mixed> */
    protected static function aturanJawaban(): array
    {
        return [
            'peserta_id' => ['required', 'integer', Rule::exists('ujian_peserta', 'id')],
            'resume_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            'jawaban_peserta' => ['sometimes', 'array', 'max:500'],
            'ragu' => ['sometimes', 'array', 'max:500'],
            'pelanggaran' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'pel_reset' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    protected static function pesertaTerkunci(int $id): UjianPeserta
    {
        $peserta = UjianPeserta::query()->with('ujian')->lockForUpdate()->findOrFail($id);

        if ($peserta->ujian->bank_soal_id === null || $peserta->ujian->trashed()) {
            throw ValidationException::withMessages(['peserta_id' => 'Ujian ini tidak tersedia.']);
        }

        return $peserta;
    }

    /** @param  array<string, mixed>  $input */
    protected static function pastikanPerangkat(Actor $actor, UjianPeserta $peserta, array $input): void
    {
        if (! $actor->isSystem() && ! $peserta->perangkatDikenal($input['resume_key'] ?? null)) {
            throw ValidationException::withMessages(['resume_key' => 'Ujian ini aktif di perangkat lain atau login Anda direset. Masuk lagi dengan token terbaru.']);
        }
    }

    protected static function lewatTenggang(UjianPeserta $peserta): bool
    {
        return $peserta->batas_pada !== null && now()->gt($peserta->batas_pada->copy()->addSeconds(self::TENGGANG));
    }

    /**
     * Simpan jawaban (kode tampil dari browser) yang sah saja; soal di luar paket peserta diabaikan. Tidak menyimpan
     * apa pun bila sesi tidak sedang dikerjakan atau sudah lewat masa tenggang.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function simpanJawaban(UjianPeserta $peserta, array $input): void
    {
        if ($peserta->status !== StatusPeserta::Mengerjakan || self::lewatTenggang($peserta)) {
            return;
        }

        $jawaban = (array) ($input['jawaban_peserta'] ?? []);
        $ragu = (array) ($input['ragu'] ?? []);
        $butir = array_column($peserta->urutan_soal_json ?? [], null, 'id');
        $ids = array_values(array_intersect(array_map(intval(...), [...array_keys($jawaban), ...array_keys($ragu)]), array_keys($butir)));

        if ($ids !== []) {
            $ada = Jawaban::query()->where('ujian_peserta_id', $peserta->id)->whereIn('soal_id', $ids)->get()->keyBy('soal_id');

            foreach (Soal::query()->withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'jenis', 'opsi_json']) as $soal) {
                $j = $ada->get($soal->id) ?? new Jawaban(['ujian_peserta_id' => $peserta->id, 'soal_id' => $soal->id, 'ragu' => false]);

                if (array_key_exists($soal->id, $jawaban)) {
                    $j->jawaban = SkorCbt::bersih($soal, UrutanBeku::dariBrowser($butir[$soal->id], $jawaban[$soal->id]));
                }

                if (array_key_exists($soal->id, $ragu)) {
                    $j->ragu = filter_var($ragu[$soal->id], FILTER_VALIDATE_BOOL);
                }

                $j->save();
            }

            $peserta->jumlah_terjawab = Jawaban::query()->where('ujian_peserta_id', $peserta->id)->get(['jawaban'])->filter(fn (Jawaban $j): bool => $j->jawaban !== null)->count();
        }

        $peserta->fill(['sinkron_pada' => now()])->save();
    }

    /**
     * Ambil hitungan terbesar antara browser dan server. Hitungan browser dari generasi lama (sebelum peringatan
     * dihapus pengawas) diabaikan.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function hitunganTerbesar(UjianPeserta $peserta, array $input, int $server): int
    {
        return (int) ($input['pel_reset'] ?? -1) === $peserta->pel_reset ? max($server, (int) ($input['pelanggaran'] ?? 0)) : $server;
    }

    /** @return array{status: string, sisa: int, pelanggaran: int, pel_reset: int, terjawab: int, pada: string} */
    protected static function keadaan(UjianPeserta $peserta): array
    {
        return [
            'status' => $peserta->status->value,
            'sisa' => $peserta->sisaDetik(),
            'pelanggaran' => $peserta->pelanggaran,
            'pel_reset' => $peserta->pel_reset,
            'terjawab' => $peserta->jumlah_terjawab,
            'pada' => now()->format('H.i.s'),
        ];
    }
}
