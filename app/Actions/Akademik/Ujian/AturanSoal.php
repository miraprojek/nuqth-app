<?php

namespace App\Actions\Akademik\Ujian;

use App\Enums\BahasaPengantar;
use App\Enums\JenisSoal;
use App\Enums\Kesulitan;
use App\Models\Mapel;
use App\Models\Soal;
use App\Models\SoalOpsi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Aturan & penyimpanan opsi soal bersama (BuatSoal, UbahSoal). */
trait AturanSoal
{
    /** @return array<string, mixed> */
    protected function aturanSoal(): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', Rule::enum(JenisSoal::class)->except([JenisSoal::Bs])],
            'pertanyaan' => ['required', 'string', 'max:10000'],
            'bahasa' => ['sometimes', Rule::enum(BahasaPengantar::class)],
            'bab' => ['nullable', 'string', 'max:100'],
            'kesulitan' => ['sometimes', Rule::enum(Kesulitan::class)],
            'kunci' => ['nullable', 'array', 'max:10'],
            'kunci.*' => ['string', 'max:200'],
            'pembahasan' => ['nullable', 'string', 'max:5000'],
            'is_aktif' => ['sometimes', 'boolean'],
            'opsi' => ['nullable', 'array', 'max:10'],
            'opsi.*.teks' => ['required', 'string', 'max:2000'],
            'opsi.*.pasangan' => ['nullable', 'string', 'max:2000'],
            'opsi.*.is_benar' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Pemeriksaan antarkolom yang tidak bisa diungkapkan dengan aturan Laravel biasa.
     *
     * @param  array<string, mixed>  $input
     */
    protected function periksaSoal(array $input): void
    {
        $jenis = JenisSoal::from((string) $input['jenis']);
        $opsi = array_values((array) ($input['opsi'] ?? []));
        $benar = count(array_filter($opsi, fn (array $o): bool => (bool) ($o['is_benar'] ?? false)));

        $galat = match ($jenis) {
            JenisSoal::Pg => count($opsi) < 2 ? 'Pilihan ganda butuh minimal 2 opsi.' : ($benar !== 1 ? 'Pilihan ganda harus punya tepat 1 kunci jawaban.' : null),
            JenisSoal::PgKompleks => count($opsi) < 2 ? 'PG kompleks butuh minimal 2 opsi.' : ($benar < 1 ? 'Tandai minimal 1 opsi benar.' : null),
            JenisSoal::Menjodohkan => count($opsi) < 2 ? 'Menjodohkan butuh minimal 2 pasangan.'
                : (count(array_filter($opsi, fn (array $o): bool => trim((string) ($o['pasangan'] ?? '')) === '')) > 0 ? 'Setiap pernyataan wajib punya pasangan.' : null),
            JenisSoal::Isian => array_filter((array) ($input['kunci'] ?? []), fn (mixed $k): bool => trim((string) $k) !== '') === [] ? 'Isian wajib punya minimal 1 kunci jawaban.' : null,
            JenisSoal::Esai, JenisSoal::Bs => null,
        };

        if ($galat !== null) {
            throw ValidationException::withMessages(['opsi' => $galat]);
        }
    }

    protected function mapelUnit(int $mapelId): Mapel
    {
        return Mapel::query()->withoutGlobalScopes()->findOrFail($mapelId);
    }

    /** @param list<array<string, mixed>> $opsi */
    protected function simpanOpsi(Soal $soal, array $opsi): void
    {
        SoalOpsi::query()->where('soal_id', $soal->id)->delete();

        if (! $soal->jenis->pakaiOpsi()) {
            return;
        }

        foreach ($opsi as $i => $o) {
            SoalOpsi::query()->create([
                'soal_id' => $soal->id,
                'urutan' => $i + 1,
                'teks' => (string) $o['teks'],
                'pasangan' => $soal->jenis === JenisSoal::Menjodohkan ? (string) ($o['pasangan'] ?? '') : null,
                'is_benar' => $soal->jenis === JenisSoal::Menjodohkan ? false : (bool) ($o['is_benar'] ?? false),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>|null
     */
    protected function kunciBersih(array $input): ?array
    {
        if (JenisSoal::from((string) $input['jenis']) !== JenisSoal::Isian) {
            return null;
        }

        return array_values(array_filter(array_map(fn (mixed $k): string => trim((string) $k), (array) ($input['kunci'] ?? [])), fn (string $k): bool => $k !== ''));
    }
}
