<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\Ujian;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tindakan pengawas atas satu peserta CBT: jeda, lanjutkan (waktu jeda dikembalikan), reset login
 * (pindah perangkat), atau tambah waktu. R1.
 */
final class AturPesertaCbt extends Action
{
    use AksesUjian;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur peserta CBT';
    }

    public function permission(): string
    {
        return 'ujian.awasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $peserta = is_numeric($input['peserta_id'] ?? null) ? UjianPeserta::query()->find((int) $input['peserta_id']) : null;

        return parent::authorize($actor, $input) && $this->bolehAwasiUjian($actor, $peserta === null ? null : Ujian::query()->withoutGlobalScopes()->find($peserta->ujian_id));
    }

    public function rules(array $input): array
    {
        return [
            'peserta_id' => ['required', 'integer', Rule::exists('ujian_peserta', 'id')->whereNull('urutan_soal_json')],
            'aksi' => ['required', Rule::in(['jeda', 'lanjut', 'reset', 'tambah_waktu'])],
            'menit' => ['required_if:aksi,tambah_waktu', 'nullable', 'integer', 'min:1', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = UjianPeserta::query()->lockForUpdate()->findOrFail($input['peserta_id']);
        $before = ['status' => $peserta->status->value, 'batas_pada' => $peserta->batas_pada?->toDateTimeString()];
        $aksi = $input['aksi'];

        if ($peserta->status === StatusPeserta::Selesai) {
            throw ValidationException::withMessages(['peserta_id' => 'Peserta sudah selesai.']);
        }

        match ($aksi) {
            'jeda' => $peserta->status === StatusPeserta::Mengerjakan
                ? $peserta->fill(['status' => StatusPeserta::Dijeda, 'dijeda_pada' => now()])
                : throw ValidationException::withMessages(['aksi' => 'Hanya peserta yang sedang mengerjakan yang bisa dijeda.']),
            'lanjut' => $peserta->status === StatusPeserta::Dijeda
                ? $peserta->fill([
                    'status' => StatusPeserta::Mengerjakan,
                    'batas_pada' => $peserta->batas_pada?->copy()->addSeconds((int) $peserta->dijeda_pada?->diffInSeconds(now(), true)),
                    'dijeda_pada' => null,
                ])
                : throw ValidationException::withMessages(['aksi' => 'Peserta tidak sedang dijeda.']),
            'reset' => $peserta->fill(['sesi_id' => null]),
            'tambah_waktu' => $peserta->batas_pada !== null
                ? $peserta->fill(['batas_pada' => $peserta->batas_pada->copy()->addMinutes((int) $input['menit'])])
                : throw ValidationException::withMessages(['aksi' => 'Peserta belum mulai mengerjakan.']),
            default => throw ValidationException::withMessages(['aksi' => 'Aksi tidak dikenal.']),
        };

        $peserta->save();
        UjianKejadian::query()->create([
            'ujian_peserta_id' => $peserta->id,
            'jenis' => $aksi,
            'keterangan' => $aksi === 'tambah_waktu' ? '+'.(int) $input['menit'].' menit' : ($input['catatan'] ?? null),
            'pada' => now(),
            'created_by' => $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['status' => $peserta->status->value, 'sisa_detik' => $peserta->sisaDetik()],
            subject: $peserta,
            before: $before,
            after: ['aksi' => $aksi, 'status' => $peserta->status->value, 'batas_pada' => $peserta->batas_pada?->toDateTimeString()],
            message: match ($aksi) {
                'jeda' => 'Peserta dijeda.',
                'lanjut' => 'Peserta dilanjutkan.',
                'reset' => 'Login peserta direset; peserta bisa masuk dari perangkat lain.',
                default => 'Waktu peserta ditambah.',
            },
        );
    }
}
