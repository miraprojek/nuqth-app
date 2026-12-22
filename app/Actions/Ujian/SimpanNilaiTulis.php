<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Models\UjianEventPeserta;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\AksesKoreksi;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nilai ujian tulis satu jadwal (Tahap 12C-2, D-156), dari grid atau impor: nilai 0–100 (2 desimal) dan, bila ada,
 * jawaban PG per nomor untuk analisis butir. Peserta yang belum berstatus dianggap hadir karena punya nilai; peserta
 * izin/sakit/alpa tanpa susulan selesai ditolak. Nilai terkunci tidak bisa diubah. R1.
 *
 * Input: ujian_tulis_jadwal_id, nilai[] {ujian_event_peserta_id, nilai (null = kosongkan), jawaban? "ABCD…" | "1A 2C"}.
 */
final class SimpanNilaiTulis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan nilai ujian tulis';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jadwal = UjianTulisJadwal::query()->find((int) ($input['ujian_tulis_jadwal_id'] ?? 0));

        return $jadwal === null ? $actor->isSystem() || $actor->can('ujian.koreksi') || $actor->can('ujian_event.view')
            : AksesKoreksi::boleh($actor, $jadwal) && $this->bolehEvent($actor, self::event($jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'nilai' => ['required', 'array', 'min:1', 'max:1000'],
            'nilai.*.ujian_event_peserta_id' => ['required', 'integer', 'distinct'],
            'nilai.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'nilai.*.jawaban' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianTulisJadwal $jadwal */
        $jadwal = UjianTulisJadwal::query()->with('mapel')->lockForUpdate()->findOrFail($input['ujian_tulis_jadwal_id']);

        if ($jadwal->nilai_dikunci_pada !== null) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Nilai jadwal ini sudah dikunci.']);
        }

        $kelas = $jadwal->kelas()->pluck('kelas_id')->all();
        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $jadwal->ujian_event_id)->whereIn('kelas_id', $kelas)
            ->whereIn('id', array_column($input['nilai'], 'ujian_event_peserta_id'))->with('santri:id,nama')->get()->keyBy('id');
        $hasil = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereIn('ujian_event_peserta_id', $peserta->keys())->get()->keyBy('ujian_event_peserta_id');
        $galat = [];
        $diubah = 0;

        foreach ($input['nilai'] as $i => $baris) {
            $id = (int) $baris['ujian_event_peserta_id'];
            $p = $peserta[$id] ?? null;
            $h = $hasil[$id] ?? new UjianTulisHasil(['ujian_tulis_jadwal_id' => $jadwal->id, 'ujian_event_peserta_id' => $id]);
            $nilai = $baris['nilai'] ?? null;

            if ($p === null) {
                $galat["nilai.{$i}"] = 'Baris ke-'.($i + 1).': peserta bukan peserta jadwal ini.';

                continue;
            }

            if ($nilai !== null && $h->kehadiran !== null && ! $h->kehadiran->ikutUjian() && $h->susulan_status !== 'selesai') {
                $galat["nilai.{$i}"] = $p->santri->nama.' tercatat '.$h->kehadiran->getLabel().'; jadwalkan susulan lebih dulu.';

                continue;
            }

            $jawaban = array_key_exists('jawaban', $baris) ? self::urai($baris['jawaban']) : $h->jawaban_json;
            $baru = ['nilai' => $nilai === null ? null : round((float) $nilai, 2), 'jawaban_json' => $jawaban];

            if ($nilai !== null && $h->kehadiran === null) {
                $baru += ['kehadiran' => KehadiranUjian::Hadir, 'cara_hadir' => 'manual'];
            }

            $lama = $h->nilai === null ? null : (float) $h->nilai;
            $h->fill($baru);

            if ($h->isDirty()) {
                $h->save();
                $diubah += ($lama !== ($baru['nilai'])) ? 1 : 0;
            }
        }

        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        $jumlah = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('nilai')->count();
        DB::table('ujian_tulis_jadwal')->where('id', $jadwal->id)->update(['jumlah_dikoreksi' => $jumlah]);

        return ActionResult::ok(
            data: ['diubah' => $diubah, 'dikoreksi' => $jumlah],
            subject: $jadwal,
            before: [],
            after: ['baris' => count($input['nilai']), 'diubah' => $diubah, 'dikoreksi' => $jumlah],
            message: "Nilai {$jadwal->mapel->nama} tingkat {$jadwal->tingkat} disimpan ({$jumlah} terkoreksi).",
        );
    }

    /**
     * Jawaban PG: "ABCD…" (urut nomor) atau "1A 2C 3:B". Huruf A–E saja; kosong = tidak menjawab.
     *
     * @return array<int, string>|null
     */
    public static function urai(?string $teks): ?array
    {
        $teks = strtoupper(trim((string) $teks));

        if ($teks === '') {
            return null;
        }

        if (preg_match_all('/(\d+)\s*[:.\-]?\s*([A-E])/', $teks, $m, PREG_SET_ORDER) > 0) {
            return collect($m)->mapWithKeys(fn (array $x): array => [(int) $x[1] => $x[2]])->sortKeys()->all();
        }

        $huruf = preg_replace('/[^A-E\-]/', '', $teks) ?? '';

        return collect(str_split($huruf))->mapWithKeys(fn (string $h, int $i): array => [$i + 1 => $h])->filter(fn (string $h): bool => $h !== '-')->all() ?: null;
    }
}
