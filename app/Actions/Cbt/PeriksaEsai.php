<?php

namespace App\Actions\Cbt;

use App\Agent\Actor;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\UjianPeserta;
use App\Support\Cbt\PenilaiSesi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Penulisan skor esai bersama Action koreksi CBT mesin baru: hanya sesi yang sudah dikumpulkan dan belum dikirim ke nilai. */
trait PeriksaEsai
{
    use KelolaJadwal;

    /** @param  array<string, mixed>  $input */
    protected function bolehKoreksi(Actor $actor, array $input): bool
    {
        $jawaban = isset($input['jawaban_id']) ? Jawaban::query()->with('peserta')->find(self::id($input, 'jawaban_id')) : null;

        return $this->bolehKelolaUjian($actor, $this->ujian($jawaban === null ? ($input['ujian_id'] ?? null) : $jawaban->peserta->ujian_id));
    }

    /** @return Builder<Jawaban> esai yang belum dinilai pada jadwal ini (`skor_maks` terisi saat sesi ditutup) */
    protected static function menunggu(int $ujianId): Builder
    {
        return Jawaban::query()->whereNull('skor')->whereNotNull('skor_maks')
            ->whereHas('peserta', fn ($q) => $q->where('ujian_id', $ujianId)->whereNull('dikirim_ke_nilai_pada')->whereIn('status', [StatusPeserta::Selesai->value, StatusPeserta::Dikick->value]));
    }

    /**
     * Tulis skor resmi lalu hitung ulang nilai tiap peserta yang terkena.
     *
     * @param  iterable<Jawaban>  $jawaban
     * @param  callable(Jawaban): float  $skor
     */
    protected static function tulisSkor(Actor $actor, iterable $jawaban, callable $skor): int
    {
        [$jumlah, $peserta] = [0, []];

        foreach ($jawaban as $j) {
            $nilai = round($skor($j), 2);
            $j->fill(['skor' => $nilai, 'is_benar' => $nilai >= (float) $j->skor_maks, 'dikoreksi_oleh' => $actor->userId, 'dikoreksi_pada' => now()])->save();
            $peserta[$j->ujian_peserta_id] = true;
            $jumlah++;
        }

        foreach (UjianPeserta::query()->whereIn('id', array_keys($peserta))->lockForUpdate()->get() as $p) {
            PenilaiSesi::hitung($p);
        }

        return $jumlah;
    }

    protected static function pastikanBisaDikoreksi(UjianPeserta $peserta): void
    {
        if (! in_array($peserta->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true)) {
            throw ValidationException::withMessages(['jawaban_id' => 'Peserta belum mengumpulkan jawabannya.']);
        }

        if ($peserta->dikirim_ke_nilai_pada !== null) {
            throw ValidationException::withMessages(['jawaban_id' => 'Nilai ujian sudah dikirim ke lembar nilai.']);
        }
    }
}
