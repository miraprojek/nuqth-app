<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Models\Soal;
use App\Models\SoalOpsi;
use App\Support\Cbt\HtmlSoal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menyalin soal dari bank lama (datar per mapel) ke bank CBT. Isian singkat menjadi esai berkata kunci. R1. */
final class SalinSoalLama extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Salin soal lama ke bank CBT';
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
            'soal_ids' => ['required', 'array', 'min:1', 'max:200'],
            'soal_ids.*' => ['integer', 'distinct', Rule::exists('soal', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        $soal = Soal::query()->withoutGlobalScopes()->with('opsi')->whereIn('id', $input['soal_ids'])->orderBy('id')->get();

        if ($soal->contains(fn (Soal $s): bool => $s->mapel_id !== $bank->mapel_id)) {
            throw ValidationException::withMessages(['soal_ids' => 'Semua soal harus dari mapel bank tujuan.']);
        }

        foreach ($soal as $s) {
            SimpanSoalBank::soalBaru($bank)->fill([...SimpanSoalBank::kolom(self::butir($s)), 'bab' => $s->bab, 'kesulitan' => $s->kesulitan])->save();
        }

        self::sentuh($bank);

        return ActionResult::ok(data: ['disalin' => $soal->count()], subject: $bank, before: [], after: ['soal_ids' => $soal->modelKeys()], message: "{$soal->count()} soal disalin ke {$bank->nama}.");
    }

    /** @return array<string, mixed> */
    private static function butir(Soal $s): array
    {
        $opsi = $s->opsi->map(fn (SoalOpsi $o): array => ['k' => (string) $o->id, 't' => HtmlSoal::dariTeks($o->teks)])->values()->all();
        [$jenis, $opsiJson, $kunci] = match ($s->jenis) {
            JenisSoal::Pg, JenisSoal::PgKompleks => [$s->jenis, $opsi, $s->opsi->where('is_benar', true)->map(fn (SoalOpsi $o): string => (string) $o->id)->values()->all()],
            JenisSoal::Menjodohkan => [$s->jenis, ['kiri' => $opsi, 'kanan' => $s->opsi->map(fn (SoalOpsi $o): array => ['k' => "k{$o->id}", 't' => HtmlSoal::dariTeks($o->pasangan)])->values()->all()], $s->opsi->mapWithKeys(fn (SoalOpsi $o): array => [$o->id => "k{$o->id}"])->all()],
            default => [JenisSoal::Esai, null, ['rubrik' => '', 'kata_kunci' => ($s->kunci ?? []) === [] ? [] : [['k' => $s->kunci, 'b' => 1]]]],
        };

        return ['jenis' => $jenis->value, 'pertanyaan' => HtmlSoal::dariTeks($s->pertanyaan), 'opsi_json' => $opsiJson, 'kunci_json' => $kunci, 'pembahasan' => HtmlSoal::dariTeks($s->pembahasan)];
    }
}
