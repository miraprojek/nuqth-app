<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Enums\ModeSkor;
use App\Models\BankSoal;
use App\Models\Soal;
use App\Support\Cbt\ButirSoal;
use App\Support\Cbt\HtmlSoal;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menambah atau mengubah satu soal di bank CBT: PG, PGK, benar–salah, menjodohkan, esai. R1. */
final class SimpanSoalBank extends Action
{
    use KelolaBank, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan soal CBT';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehBank($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'bank_soal_id' => ['required', 'integer', self::bankAda()],
            'soal_id' => ['sometimes', 'nullable', 'integer', Rule::exists('soal', 'id')->where('bank_soal_id', self::id($input, 'bank_soal_id') ?? 0)->whereNull('deleted_at')],
            ...self::aturanButir(),
        ];
    }

    /** @return array<string, mixed> */
    public static function aturanButir(): array
    {
        return [
            'jenis' => ['required', Rule::enum(JenisSoal::class)->only(ButirSoal::TIPE)],
            'pertanyaan' => ['required', 'string', 'max:50000'],
            'opsi_json' => ['present', 'nullable', 'array', 'max:20'],
            'kunci_json' => ['present', 'nullable', function (string $atribut, mixed $nilai, Closure $gagal): void {
                if (! is_string($nilai) && ! is_array($nilai)) {
                    $gagal('Kunci jawaban tidak dikenali.');
                }
            }],
            'bobot' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'mode_skor' => ['sometimes', 'nullable', Rule::enum(ModeSkor::class)],
            'level_kognitif' => ['sometimes', 'nullable', Rule::in(['C1', 'C2', 'C3', 'C4', 'C5', 'C6'])],
            'arah_teks' => ['sometimes', 'nullable', Rule::in(['auto', 'rtl', 'ltr'])],
            'pembahasan' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        $soal = isset($input['soal_id']) ? Soal::query()->withoutGlobalScopes()->findOrFail($input['soal_id']) : self::soalBaru($bank);
        [$before, $after] = $this->ubahModel($soal, self::kolom($input, self::gambarBank($bank)));

        if ($after !== []) {
            self::sentuh($bank);
        }

        return ActionResult::ok(data: ['id' => $soal->id, 'nomor' => $soal->nomor], subject: $soal, before: $before, after: $after, message: "Soal nomor {$soal->nomor} tersimpan.");
    }

    public static function soalBaru(BankSoal $bank): Soal
    {
        return new Soal([
            'bank_soal_id' => $bank->id,
            'unit_id' => $bank->unit_id,
            'mapel_id' => $bank->mapel_id,
            'pegawai_id' => $bank->pegawai_id,
            'nomor' => (int) $bank->soal()->max('nomor') + 1,
        ]);
    }

    /**
     * Butir masukan → kolom baku (HTML bersih, opsi/kunci tervalidasi).
     *
     * @param  array<string, mixed>  $butir
     * @param  list<int>  $gambar
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function kolom(array $butir, array $gambar = []): array
    {
        $jenis = JenisSoal::from((string) $butir['jenis']);
        $tanya = HtmlSoal::bersih((string) $butir['pertanyaan'], $gambar);

        if (HtmlSoal::kosong($tanya)) {
            throw ValidationException::withMessages(['pertanyaan' => 'Pertanyaan masih kosong.']);
        }

        ['opsi' => $opsi, 'kunci' => $kunci] = ButirSoal::baku($jenis, $butir['opsi_json'] ?? null, $butir['kunci_json'] ?? null, $gambar);

        return [
            'jenis' => $jenis,
            'pertanyaan' => $tanya,
            'opsi_json' => $opsi,
            'kunci_json' => $kunci,
            'bobot' => $butir['bobot'] ?? ButirSoal::bobotBawaan($jenis),
            'mode_skor' => $butir['mode_skor'] ?? ModeSkor::Parsial->value,
            'level_kognitif' => $butir['level_kognitif'] ?? null,
            'arah_teks' => $butir['arah_teks'] ?? 'auto',
            'pembahasan' => HtmlSoal::bersih($butir['pembahasan'] ?? null, $gambar) ?: null,
        ];
    }
}
