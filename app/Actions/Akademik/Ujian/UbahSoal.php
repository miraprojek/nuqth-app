<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Soal;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah soal milik sendiri (staf kurikulum boleh semua). Soal yang sudah dipakai ujian terbit tidak
 * boleh diubah isi/kuncinya agar skor tidak berubah diam-diam — gandakan soal bila perlu. R1.
 */
final class UbahSoal extends Action
{
    use AturanSoal, CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! $this->bolehUnitTarget($actor, Soal::class, self::id($input, 'soal_id'))) {
            return false;
        }

        return self::milik($actor, self::id($input, 'soal_id'));
    }

    public static function milik(Actor $actor, ?int $soalId): bool
    {
        if ($soalId === null || AksesNilai::kurikulum($actor)) {
            return true;
        }

        $pembuat = DB::table('soal')->where('id', $soalId)->value('pegawai_id');

        return $pembuat === null || ($actor->userId !== null && (int) $pembuat === AksesKelas::pegawaiId($actor->userId));
    }

    public function rules(array $input): array
    {
        return ['soal_id' => ['required', 'integer', Rule::exists('soal', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')], ...$this->aturanSoal()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $soal = Soal::query()->withoutGlobalScopes()->with('opsi')->findOrFail($input['soal_id']);
        $this->periksaSoal($input);
        $mapel = $this->mapelUnit((int) $input['mapel_id']);

        if ($mapel->unit_id !== $soal->unit_id) {
            throw ValidationException::withMessages(['mapel_id' => 'Mata pelajaran milik unit lain.']);
        }

        $dipakai = DB::table('ujian_soal')->join('ujian', 'ujian.id', '=', 'ujian_soal.ujian_id')
            ->where('ujian_soal.soal_id', $soal->id)->where('ujian.status', '!=', StatusUjian::Draft->value)->exists();

        $opsiLama = $soal->opsi->map(fn ($o): array => ['teks' => $o->teks, 'pasangan' => $o->pasangan, 'is_benar' => $o->is_benar])->all();
        $opsiBaru = array_map(fn (array $o): array => [
            'teks' => (string) $o['teks'],
            'pasangan' => isset($o['pasangan']) && $o['pasangan'] !== '' ? (string) $o['pasangan'] : null,
            'is_benar' => (bool) ($o['is_benar'] ?? false),
        ], array_values((array) ($input['opsi'] ?? [])));
        $isiBerubah = $soal->pertanyaan !== $input['pertanyaan'] || $soal->jenis->value !== $input['jenis']
            || $soal->kunci !== $this->kunciBersih($input) || ($soal->jenis->pakaiOpsi() && $opsiLama !== $opsiBaru);

        if ($dipakai && $isiBerubah) {
            throw ValidationException::withMessages(['soal_id' => 'Soal sudah dipakai ujian terbit; isi & kunci tidak bisa diubah. Gandakan soal untuk versi baru.']);
        }

        [$before, $after] = $this->ubahModel($soal, [
            'mapel_id' => $mapel->id,
            'jenis' => $input['jenis'],
            'pertanyaan' => $input['pertanyaan'],
            'bahasa' => $input['bahasa'] ?? $soal->bahasa,
            'bab' => $input['bab'] ?? null,
            'kesulitan' => $input['kesulitan'] ?? $soal->kesulitan,
            'kunci' => $this->kunciBersih($input),
            'pembahasan' => $input['pembahasan'] ?? null,
            'is_aktif' => $input['is_aktif'] ?? $soal->is_aktif,
        ]);

        if (! $dipakai && $opsiLama !== $opsiBaru) {
            $this->simpanOpsi($soal->refresh(), $opsiBaru);
            $before['opsi'] = count($opsiLama);
            $after['opsi'] = count($opsiBaru);
        }

        if ($after === []) {
            return ActionResult::ok(data: ['id' => $soal->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        unset($before['pertanyaan'], $after['pertanyaan'], $before['pembahasan'], $after['pembahasan']);

        return ActionResult::ok(data: ['id' => $soal->id], subject: $soal, before: $before, after: $after === [] ? ['pertanyaan' => '(diubah)'] : $after, message: 'Soal diperbarui.');
    }
}
