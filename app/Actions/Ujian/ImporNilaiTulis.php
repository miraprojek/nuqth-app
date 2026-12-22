<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEventPeserta;
use App\Models\UjianTulisJadwal;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Impor nilai ujian tulis dari .xlsx templat jadwal (Tahap 12C-2, D-156): kolom "No Peserta", "Nilai", dan opsional
 * "Jawaban". Baris dicocokkan lewat nomor peserta event; aturan nilai sama dengan grid (SimpanNilaiTulis). Pratinjau
 * lewat dry run. R1.
 *
 * Input: ujian_tulis_jadwal_id, berkas (path di disk lokal, folder ujian-nilai/unggah).
 */
final class ImporNilaiTulis extends Action
{
    use AksesEvent;

    public const DISK = 'local';

    public const SEMENTARA = 'ujian-nilai/unggah';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Impor nilai ujian tulis';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return app(SimpanNilaiTulis::class)->authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'berkas' => ['required', 'string', 'max:255', 'starts_with:'.self::SEMENTARA.'/', 'ends_with:.xlsx'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = UjianTulisJadwal::query()->findOrFail($input['ujian_tulis_jadwal_id']);
        $path = (string) $input['berkas'];

        if (str_contains($path, '..') || ! Storage::disk(self::DISK)->exists($path)) {
            throw ValidationException::withMessages(['berkas' => 'Berkas tidak ditemukan. Unggah ulang.']);
        }

        $baris = self::baca(Storage::disk(self::DISK)->path($path));
        $nomor = UjianEventPeserta::query()->where('ujian_event_id', $jadwal->ujian_event_id)->whereIn('no_peserta', array_column($baris, 'no'))->pluck('id', 'no_peserta');
        $galat = [];
        $nilai = [];

        foreach ($baris as $b) {
            $id = $nomor[$b['no']] ?? null;

            if ($id === null) {
                $galat[] = "Baris {$b['baris']}: nomor peserta {$b['no']} tidak dikenal.";

                continue;
            }

            if ($b['nilai'] !== null && (! is_numeric($b['nilai']) || (float) $b['nilai'] < 0 || (float) $b['nilai'] > 100)) {
                $galat[] = "Baris {$b['baris']}: nilai \"{$b['nilai']}\" harus angka 0–100.";

                continue;
            }

            $nilai[] = array_filter([
                'ujian_event_peserta_id' => $id,
                'nilai' => $b['nilai'] === null ? null : round((float) $b['nilai'], 2),
                'jawaban' => $b['jawaban'],
            ], fn ($v, string $k): bool => $k !== 'jawaban' || $v !== null, ARRAY_FILTER_USE_BOTH);
        }

        if ($galat !== []) {
            throw ValidationException::withMessages(['berkas' => array_slice($galat, 0, 10)]);
        }

        if ($nilai === []) {
            throw ValidationException::withMessages(['berkas' => 'Tidak ada baris nilai di berkas.']);
        }

        $hasil = app(SimpanNilaiTulis::class)->handle($actor, ['ujian_tulis_jadwal_id' => $jadwal->id, 'nilai' => $nilai]);

        return ActionResult::ok(
            data: [...$hasil->data, 'baris' => count($nilai)],
            subject: $jadwal,
            before: [],
            after: ['baris' => count($nilai), 'diubah' => $hasil->data['diubah']],
            message: count($nilai).' baris nilai dibaca. '.$hasil->message,
        );
    }

    /**
     * Lembar pertama; judul kolom dicari tanpa peduli huruf besar/spasi.
     *
     * @return list<array{baris: int, no: string, nilai: string|null, jawaban: string|null}>
     */
    public static function baca(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $kolom = null;
        $hasil = [];

        try {
            foreach ($reader->getSheetIterator() as $lembar) {
                foreach ($lembar->getRowIterator() as $n => $row) {
                    $sel = array_map(function (Cell $c): ?string {
                        $v = $c->getValue();
                        $t = trim($v instanceof DateTimeInterface ? $v->format('Y-m-d') : (string) $v);

                        return $t === '' ? null : $t;
                    }, $row->getCells());

                    if ($kolom === null) {
                        $judul = array_map(fn (?string $j): string => Str::of((string) $j)->lower()->replaceMatches('/[^a-z]/', '')->value(), $sel);
                        $kolom = ['no' => array_search('nopeserta', $judul, true), 'nilai' => array_search('nilai', $judul, true), 'jawaban' => array_search('jawaban', $judul, true)];

                        if ($kolom['no'] === false || $kolom['nilai'] === false) {
                            throw ValidationException::withMessages(['berkas' => 'Kolom "No Peserta" dan "Nilai" wajib ada di baris pertama. Pakai templat dari aplikasi.']);
                        }

                        continue;
                    }

                    $no = $sel[$kolom['no']] ?? null;

                    if ($no === null) {
                        continue;
                    }

                    if (count($hasil) >= 1000) {
                        throw ValidationException::withMessages(['berkas' => 'Maksimal 1000 baris per berkas.']);
                    }

                    $hasil[] = ['baris' => (int) $n, 'no' => $no, 'nilai' => isset($sel[$kolom['nilai']]) ? str_replace(',', '.', $sel[$kolom['nilai']]) : null,
                        'jawaban' => $kolom['jawaban'] === false ? null : ($sel[$kolom['jawaban']] ?? null)];
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return $hasil;
    }
}
