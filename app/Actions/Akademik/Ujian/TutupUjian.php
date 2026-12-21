<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Support\Akademik\PenilaiPeserta;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menutup ujian: peserta yang masih mengerjakan/dijeda dikumpulkan & dinilai otomatis. R1. */
final class TutupUjian extends Action
{
    use AksesUjian;

    public function __construct(private readonly PenilaiPeserta $penilai) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tutup ujian';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);

        if ($ujian->status !== StatusUjian::Terbit) {
            throw ValidationException::withMessages(['ujian_id' => 'Hanya ujian terbit yang bisa ditutup.']);
        }

        $aktif = UjianPeserta::query()->where('ujian_id', $ujian->id)
            ->whereIn('status', [StatusPeserta::Mengerjakan->value, StatusPeserta::Dijeda->value])->get();

        foreach ($aktif as $p) {
            $p->fill(['status' => StatusPeserta::Selesai, 'selesai_pada' => now(), 'sesi_id' => null])->save();
            $this->penilai->hitung($p);
            UjianKejadian::query()->create(['ujian_peserta_id' => $p->id, 'jenis' => 'waktu_habis', 'keterangan' => 'Ujian ditutup', 'pada' => now(), 'created_by' => $actor->userId]);
        }

        $ujian->fill(['status' => StatusUjian::Selesai])->save();

        return ActionResult::ok(
            data: ['dikumpulkan_paksa' => $aktif->count()],
            subject: $ujian,
            before: ['status' => StatusUjian::Terbit->value],
            after: ['status' => StatusUjian::Selesai->value, 'dikumpulkan_paksa' => $aktif->count()],
            message: "Ujian {$ujian->judul} ditutup.",
        );
    }
}
